import { exportMethod as aiExport, stream as aiStream } from '@/routes/ai-assistant';
import { toUrl } from '@/lib/utils';

export type ChatMessage = {
    id: string;
    role: 'user' | 'assistant';
    content: string;
    reasoning: string;
    model?: string;
    latencyMs?: number;
    stopped?: boolean;
    attachedContext?: boolean;
    finishReason?: string | null;
};

type StreamEvent =
    | { type: 'delta'; text: string }
    | { type: 'reasoning'; text: string }
    | { type: 'done'; model: string; latencyMs: number; finishReason?: string | null }
    | { type: 'error'; message: string };

function getXsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

function makeId(): string {
    return `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
}

// Module-level reactive state so chat persists across SPA page switches
let messages = $state<ChatMessage[]>([]);
let streaming = $state(false);
let error = $state<string | null>(null);
let lastFailedPrompt = $state<string | null>(null);
let includeContext = $state(true);

let activeController: AbortController | null = null;
let chatEpoch = 0;

export function getChatState() {
    return {
        get messages() {
            return messages;
        },
        get streaming() {
            return streaming;
        },
        get error() {
            return error;
        },
        get lastFailedPrompt() {
            return lastFailedPrompt;
        },
        get includeContext() {
            return includeContext;
        },
        set includeContext(value: boolean) {
            includeContext = value;
        },
    };
}

export function stopStream(): void {
    if (activeController) {
        activeController.abort();
        activeController = null;
    }

    if (streaming) {
        streaming = false;
        const last = messages[messages.length - 1];

        if (last && last.role === 'assistant') {
            if (last.content.trim() === '' && last.reasoning.trim() === '') {
                messages = messages.slice(0, -1);
            } else {
                messages = messages.map((m, idx) =>
                    idx === messages.length - 1
                        ? { ...m, stopped: true, finishReason: 'cancelled' }
                        : m,
                );
            }
        }
    }
}

export function clearChat(): void {
    chatEpoch += 1;
    stopStream();
    messages = [];
    error = null;
    lastFailedPrompt = null;
}

export async function sendMessage(
    prompt: string,
    options?: {
        onRestorePrompt?: (text: string) => void;
    },
): Promise<void> {
    const trimmed = prompt.trim();

    if (trimmed === '' || streaming) {
        return;
    }

    error = null;
    lastFailedPrompt = null;

    const userMsg: ChatMessage = {
        id: makeId(),
        role: 'user',
        content: trimmed,
        reasoning: '',
        attachedContext: includeContext,
    };

    messages = [...messages, userMsg];
    await runStreamForHistory(messages.length - 1, options?.onRestorePrompt);
}

export async function regenerateLast(): Promise<void> {
    if (streaming || messages.length === 0) {
        return;
    }

    const last = messages[messages.length - 1];

    if (last.role === 'assistant') {
        messages = messages.slice(0, -1);
    }

    if (messages.length === 0 || messages[messages.length - 1].role !== 'user') {
        return;
    }

    error = null;
    lastFailedPrompt = null;
    await runStreamForHistory(messages.length - 1);
}

export async function editAndResend(messageId: string, newContent: string): Promise<void> {
    const trimmed = newContent.trim();

    if (trimmed === '' || streaming) {
        return;
    }

    const index = messages.findIndex((m) => m.id === messageId && m.role === 'user');

    if (index === -1) {
        return;
    }

    error = null;
    lastFailedPrompt = null;
    const updated: ChatMessage = {
        ...messages[index],
        content: trimmed,
        attachedContext: includeContext,
    };

    messages = [...messages.slice(0, index), updated];
    await runStreamForHistory(index);
}

async function runStreamForHistory(
    userIndex: number,
    onRestorePrompt?: (text: string) => void,
): Promise<void> {
    const myEpoch = ++chatEpoch;
    const controller = new AbortController();
    activeController = controller;
    streaming = true;

    const historyPayload = messages.slice(0, userIndex + 1).map((m) => ({
        role: m.role,
        content: m.content,
    }));
    const userText = messages[userIndex]?.content ?? '';

    const assistantId = makeId();
    messages = [
        ...messages,
        {
            id: assistantId,
            role: 'assistant',
            content: '',
            reasoning: '',
            attachedContext: includeContext,
        },
    ];

    let pendingDelta = '';
    let pendingReasoning = '';
    let receivedAnyText = false;
    let rafHandle: number | null = null;

    const flushFrame = () => {
        rafHandle = null;

        if (myEpoch !== chatEpoch || (pendingDelta === '' && pendingReasoning === '')) {
            return;
        }

        const deltaChunk = pendingDelta;
        const reasoningChunk = pendingReasoning;
        pendingDelta = '';
        pendingReasoning = '';

        messages = messages.map((m) =>
            m.id === assistantId
                ? {
                      ...m,
                      content: m.content + deltaChunk,
                      reasoning: m.reasoning + reasoningChunk,
                  }
                : m,
        );
    };

    const scheduleFlush = () => {
        if (rafHandle !== null) {
            return;
        }

        if (typeof requestAnimationFrame === 'function') {
            rafHandle = requestAnimationFrame(flushFrame);
        } else {
            flushFrame();
        }
    };

    try {
        const res = await fetch(toUrl(aiStream()), {
            method: 'POST',
            credentials: 'same-origin',
            signal: controller.signal,
            headers: {
                Accept: 'text/event-stream',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': getXsrfToken(),
            },
            body: JSON.stringify({
                messages: historyPayload,
                include_context: includeContext,
            }),
        });

        if (!res.ok || !res.body) {
            const payload = (await res.json().catch(() => null)) as { message?: string } | null;
            throw new Error(payload?.message ?? `HTTP ${res.status} error`);
        }

        const reader = res.body.getReader();
        const decoder = new TextDecoder('utf-8');
        let buffer = '';

        while (true) {
            const { value, done } = await reader.read();

            if (done) {
                break;
            }

            if (myEpoch !== chatEpoch) {
                return;
            }

            buffer += decoder.decode(value, { stream: true });
            let newlineIdx: number;

            while ((newlineIdx = buffer.indexOf('\n')) !== -1) {
                const rawLine = buffer.slice(0, newlineIdx).replace(/\r$/, '');
                buffer = buffer.slice(newlineIdx + 1);

                if (!rawLine.startsWith('data:')) {
                    continue;
                }

                const jsonStr = rawLine.slice(5).trim();

                if (jsonStr === '' || jsonStr === '[DONE]') {
                    continue;
                }

                let event: StreamEvent;

                try {
                    event = JSON.parse(jsonStr) as StreamEvent;
                } catch {
                    continue;
                }

                if (event.type === 'delta') {
                    receivedAnyText = true;
                    pendingDelta += event.text;
                    scheduleFlush();
                } else if (event.type === 'reasoning') {
                    pendingReasoning += event.text;
                    scheduleFlush();
                } else if (event.type === 'done') {
                    if (rafHandle !== null && typeof cancelAnimationFrame === 'function') {
                        cancelAnimationFrame(rafHandle);
                        rafHandle = null;
                    }

                    flushFrame();
                    messages = messages.map((m) =>
                        m.id === assistantId
                            ? {
                                  ...m,
                                  model: event.model,
                                  latencyMs: event.latencyMs,
                                  finishReason: event.finishReason ?? null,
                              }
                            : m,
                    );
                } else if (event.type === 'error') {
                    throw new Error(event.message);
                }
            }
        }

        flushFrame();
    } catch (err) {
        if (controller.signal.aborted || myEpoch !== chatEpoch) {
            return;
        }

        const msg = err instanceof Error ? err.message : 'Unexpected streaming error.';
        error = msg;

        if (!receivedAnyText) {
            // Remove empty assistant turn and failed user turn, restore prompt
            messages = messages.filter((m) => m.id !== assistantId && m.id !== messages[userIndex]?.id);
            lastFailedPrompt = userText;
            onRestorePrompt?.(userText);
        }
    } finally {
        if (rafHandle !== null && typeof cancelAnimationFrame === 'function') {
            cancelAnimationFrame(rafHandle);
        }

        if (activeController === controller) {
            activeController = null;
            streaming = false;
        }
    }
}

export async function exportTranscript(): Promise<void> {
    if (messages.length === 0) {
        return;
    }

    const res = await fetch(toUrl(aiExport()), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'text/markdown',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': getXsrfToken(),
        },
        body: JSON.stringify({
            messages: messages.map((m) => ({ role: m.role, content: m.content })),
        }),
    });

    if (!res.ok) {
        throw new Error(`Export failed (HTTP ${res.status}).`);
    }

    const blob = await res.blob();
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `ningrat-olt-ai-${new Date().toISOString().slice(0, 10)}.md`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}
