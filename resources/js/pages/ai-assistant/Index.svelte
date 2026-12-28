<script module lang="ts">
    import { index as aiAssistantIndex } from '@/routes/ai-assistant';

    export const layout = {
        breadcrumbs: [
            {
                title: 'AI Assistant',
                href: aiAssistantIndex(),
            },
        ],
    };
</script>

<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import ArrowDown from '@lucide/svelte/icons/arrow-down';
    import ArrowUp from '@lucide/svelte/icons/arrow-up';
    import Check from '@lucide/svelte/icons/check';
    import Copy from '@lucide/svelte/icons/copy';
    import Download from '@lucide/svelte/icons/download';
    import Pencil from '@lucide/svelte/icons/pencil';
    import Radio from '@lucide/svelte/icons/radio';
    import RotateCw from '@lucide/svelte/icons/rotate-cw';
    import Settings from '@lucide/svelte/icons/settings';
    import Sparkles from '@lucide/svelte/icons/sparkles';
    import Square from '@lucide/svelte/icons/square';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import TriangleExclamationPoint from '@lucide/svelte/icons/triangle-exclamation-point';
    import AppHead from '@/components/AppHead.svelte';
    import MarkdownRenderer from '@/components/ai/MarkdownRenderer.svelte';
    import { Button } from '@/components/ui/button';
    import {
        clearChat,
        editAndResend,
        exportTranscript,
        getChatState,
        regenerateLast,
        sendMessage,
        stopStream,
    } from '@/lib/ai-chat.svelte';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import { edit as aiSettingsEdit } from '@/routes/ai-settings';

    let {
        aiConfig,
        contextSummary,
    }: {
        aiConfig: {
            provider: string;
            base_url: string;
            model: string;
            include_context: boolean;
            has_key: boolean;
            insecure_transport_warning: boolean;
        };
        contextSummary: {
            olts: number;
            onu_total: number;
            onu_online: number;
            onu_offline: number;
            onu_weak: number;
            app_errors?: number;
            failed_jobs?: number;
        };
    } = $props();

    const can = $derived(page.props.auth?.can);
    const chat = getChatState();

    let prompt = $state('');
    let textareaEl = $state<HTMLTextAreaElement | null>(null);
    let scrollEl = $state<HTMLDivElement | null>(null);
    let isNearBottom = $state(true);
    let copiedId = $state<string | null>(null);
    let exporting = $state(false);

    // Inline Edit & Resend state (with in-page confirmation if later turns exist)
    let editingId = $state<string | null>(null);
    let editingText = $state('');
    let pendingReplaceCount = $state(0);

    const isConfigured = $derived(
        aiConfig.provider === 'ollama' || aiConfig.provider === 'custom' || aiConfig.has_key,
    );

    const starterPrompts = [
        {
            title: 'Summarize network health',
            text: 'Give me a concise health assessment across all OLTs, highlighting offline ONUs and any circuit breakers.',
        },
        {
            title: 'Diagnose offline ONUs',
            text: 'Review the offline ONUs and their reasons. Which ones look like power outages vs fiber cuts?',
        },
        {
            title: 'Find weak RX signals',
            text: 'List the weakest RX optical readings in a Markdown table and suggest read-only verification steps.',
        },
        {
            title: 'Analyze recent failures',
            text: 'Review recent application error logs, failed queue jobs, and failed OLT commands. Summarize root causes and safe checks to run.',
        },
    ];

    $effect(() => {
        // Initialize includeContext from saved config when chat is empty
        if (chat.messages.length === 0) {
            chat.includeContext = aiConfig.include_context;
        }
    });

    $effect(() => {
        // Auto-scroll when new tokens arrive if user is near bottom
        const last = chat.messages[chat.messages.length - 1];
        void chat.messages.length;
        void last?.content.length;
        void last?.reasoning.length;

        if (isNearBottom && scrollEl) {
            scrollEl.scrollTop = scrollEl.scrollHeight;
        }
    });

    function resizeTextarea() {
        if (!textareaEl) {
            return;
        }

        textareaEl.style.height = 'auto';
        textareaEl.style.height = `${Math.min(textareaEl.scrollHeight, 168)}px`;
    }

    function handleScroll() {
        if (!scrollEl) {
            return;
        }

        const distance = scrollEl.scrollHeight - scrollEl.scrollTop - scrollEl.clientHeight;
        isNearBottom = distance < 100;
    }

    function scrollToBottom() {
        if (scrollEl) {
            scrollEl.scrollTo({ top: scrollEl.scrollHeight, behavior: 'smooth' });
            isNearBottom = true;
        }
    }

    async function handleSend(text?: string) {
        const value = (text ?? prompt).trim();

        if (value === '' || chat.streaming) {
            return;
        }

        prompt = '';
        if (textareaEl) {
            textareaEl.style.height = 'auto';
        }

        isNearBottom = true;
        await sendMessage(value, {
            onRestorePrompt: (restored) => {
                prompt = restored;
                queueMicrotask(resizeTextarea);
            },
        });
    }

    function handleKeydown(e: KeyboardEvent) {
        // IME safety: never send while composing
        if (e.isComposing || e.keyCode === 229) {
            return;
        }

        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            handleSend();
        }
    }

    function copyMessage(id: string, text: string) {
        navigator.clipboard?.writeText(text);
        copiedId = id;
        setTimeout(() => {
            if (copiedId === id) {
                copiedId = null;
            }
        }, 1500);
    }

    function startEdit(id: string, text: string) {
        editingId = id;
        editingText = text;
        pendingReplaceCount = 0;
    }

    function requestSaveEdit(id: string) {
        const idx = chat.messages.findIndex((m) => m.id === id);

        if (idx === -1) {
            return;
        }

        const laterTurns = chat.messages.length - idx - 1;

        if (laterTurns > 0 && pendingReplaceCount === 0) {
            pendingReplaceCount = laterTurns;
            return;
        }

        const nextText = editingText;
        editingId = null;
        editingText = '';
        pendingReplaceCount = 0;
        isNearBottom = true;
        editAndResend(id, nextText);
    }

    async function handleExport() {
        exporting = true;

        try {
            await exportTranscript();
            notify.success('Transcript exported to Markdown.');
        } catch (err) {
            notify.error(err instanceof Error ? err.message : 'Export failed.');
        } finally {
            exporting = false;
        }
    }
</script>

<AppHead title="AI Assistant" />

<div class="relative flex h-[calc(100vh-4rem)] flex-col overflow-hidden">
    <!-- Top Bar -->
    <div class="flex items-center justify-between gap-3 border-b border-border bg-background/80 px-4 py-2.5 backdrop-blur">
        <div class="flex items-center gap-2.5">
            <Sparkles class="size-4 text-primary" />
            <span class="text-sm font-semibold">AI Assistant</span>
            <span class="hidden rounded-full border border-border bg-muted/50 px-2 py-0.5 font-mono text-[11px] text-muted-foreground sm:inline-flex">
                {aiConfig.provider} · {aiConfig.model || 'unconfigured'}
            </span>
        </div>

        <div class="flex items-center gap-1.5">
            {#if chat.messages.length > 0}
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    disabled={exporting || chat.streaming}
                    onclick={handleExport}
                >
                    <Download class="mr-1.5 size-3.5" />
                    Export
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onclick={clearChat}
                >
                    <Trash2 class="mr-1.5 size-3.5" />
                    Clear
                </Button>
            {/if}
            {#if can?.settings.viewAny}
                <Button asChild variant="outline" size="sm">
                    {#snippet children(props)}
                        <Link {...props} href={toUrl(aiSettingsEdit())}>
                            <Settings class="mr-1.5 size-3.5" />
                            Configure
                        </Link>
                    {/snippet}
                </Button>
            {/if}
        </div>
    </div>

    <!-- Messages Scroll Area -->
    <div
        bind:this={scrollEl}
        onscroll={handleScroll}
        class="flex-1 overflow-y-auto px-4 py-6"
    >
        <div class="mx-auto flex w-full max-w-[820px] flex-col gap-6">
            {#if !isConfigured}
                <div class="flex items-start gap-2.5 rounded-xl border border-amber-500/30 bg-amber-500/10 p-3.5 text-sm text-amber-800 dark:text-amber-200">
                    <TriangleExclamationPoint class="mt-0.5 size-4 shrink-0" />
                    <div class="flex-1">
                        <p class="font-medium">No AI provider key configured</p>
                        <p class="mt-0.5 text-xs opacity-90">
                            Configure an OpenAI, Anthropic, Gemini, Ollama, or custom endpoint in Settings → AI & MCP before chatting.
                        </p>
                    </div>
                </div>
            {/if}

            {#if chat.messages.length === 0}
                <!-- Welcome / Empty State -->
                <div class="flex flex-col items-center gap-6 py-8 text-center">
                    <div class="flex size-12 items-center justify-center rounded-2xl border border-border bg-primary/10 text-primary">
                        <Sparkles class="size-6" />
                    </div>

                    <div class="space-y-2">
                        <h1 class="text-2xl font-semibold tracking-tight">
                            Ask about your OLT network
                        </h1>
                        <p class="mx-auto max-w-md text-sm text-muted-foreground">
                            Read-only advisory analyst grounded in live device health, offline ONUs, optical readings, and command logs.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center justify-center gap-2 text-xs">
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1">
                            <Radio class="size-3.5 text-emerald-500" />
                            <span>{contextSummary.olts} OLTs</span>
                        </span>
                        <span class="rounded-full border border-border bg-card px-3 py-1">
                            {contextSummary.onu_online} online · {contextSummary.onu_offline} offline · {contextSummary.onu_weak} weak RX
                        </span>
                    </div>

                    <div class="grid w-full gap-3 pt-2 text-left sm:grid-cols-2">
                        {#each starterPrompts as item (item.title)}
                            <button
                                type="button"
                                class="rounded-xl border border-border bg-card p-4 text-left transition hover:border-primary/50 hover:bg-muted/40"
                                onclick={() => handleSend(item.text)}
                            >
                                <p class="text-sm font-medium text-foreground">{item.title}</p>
                                <p class="mt-1 text-xs text-muted-foreground line-clamp-2">{item.text}</p>
                            </button>
                        {/each}
                    </div>

                    <p class="max-w-lg text-[11px] text-muted-foreground">
                        Privacy note: When Live Context is enabled, sanitized device names, ONU statuses, optical values, and recent command error summaries are sent to your configured AI provider. API keys and passwords are never included.
                    </p>
                </div>
            {:else}
                {#each chat.messages as msg, idx (msg.id)}
                    {#if msg.role === 'user'}
                        <div class="group flex flex-col items-end gap-1">
                            {#if editingId === msg.id}
                                <div class="w-full max-w-[85%] rounded-2xl border border-primary/40 bg-card p-3">
                                    <textarea
                                        bind:value={editingText}
                                        rows={3}
                                        class="w-full resize-none bg-transparent text-sm outline-none"
                                    ></textarea>
                                    {#if pendingReplaceCount > 0}
                                        <p class="mt-2 rounded bg-amber-500/10 px-2.5 py-1.5 text-xs text-amber-700 dark:text-amber-300">
                                            Saving this edit will replace {pendingReplaceCount} later message{pendingReplaceCount === 1 ? '' : 's'}. Click Confirm to proceed.
                                        </p>
                                    {/if}
                                    <div class="mt-2 flex justify-end gap-2">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onclick={() => {
                                                editingId = null;
                                                pendingReplaceCount = 0;
                                            }}
                                        >
                                            Cancel
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            onclick={() => requestSaveEdit(msg.id)}
                                        >
                                            {pendingReplaceCount > 0 ? 'Confirm & Resend' : 'Save & Resend'}
                                        </Button>
                                    </div>
                                </div>
                            {:else}
                                <div class="max-w-[85%] rounded-2xl rounded-br-sm bg-primary/10 px-4 py-2.5 text-[14px] leading-relaxed text-foreground">
                                    <p class="whitespace-pre-wrap break-words">{msg.content}</p>
                                </div>
                                {#if !chat.streaming}
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[11px] text-muted-foreground opacity-0 transition group-hover:opacity-100 hover:bg-muted hover:text-foreground"
                                        onclick={() => startEdit(msg.id, msg.content)}
                                    >
                                        <Pencil class="size-3" />
                                        Edit
                                    </button>
                                {/if}
                            {/if}
                        </div>
                    {:else}
                        <div class="flex gap-3">
                            <div class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full border border-border bg-muted/50 text-primary">
                                <Sparkles class="size-3.5" />
                            </div>
                            <div class="min-w-0 flex-1 space-y-2">
                                {#if msg.content === '' && msg.reasoning === '' && chat.streaming && idx === chat.messages.length - 1}
                                    <div class="flex items-center gap-2 py-1 text-xs text-muted-foreground">
                                        <span class="size-2 animate-pulse rounded-full bg-primary"></span>
                                        <span>Thinking…</span>
                                    </div>
                                {:else}
                                    <MarkdownRenderer
                                        content={msg.content}
                                        reasoning={msg.reasoning}
                                        streaming={chat.streaming && idx === chat.messages.length - 1}
                                    />
                                {/if}

                                {#if !(chat.streaming && idx === chat.messages.length - 1)}
                                    <div class="flex flex-wrap items-center gap-2 pt-1 text-[11px] text-muted-foreground">
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 hover:bg-muted hover:text-foreground"
                                            onclick={() => copyMessage(msg.id, msg.content)}
                                        >
                                            {#if copiedId === msg.id}
                                                <Check class="size-3 text-emerald-500" />
                                                <span>Copied</span>
                                            {:else}
                                                <Copy class="size-3" />
                                                <span>Copy</span>
                                            {/if}
                                        </button>

                                        {#if idx === chat.messages.length - 1}
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 hover:bg-muted hover:text-foreground"
                                                onclick={() => regenerateLast()}
                                            >
                                                <RotateCw class="size-3" />
                                                <span>Regenerate</span>
                                            </button>
                                        {/if}

                                        {#if msg.stopped}
                                            <span class="rounded bg-muted px-1.5 py-0.5 font-medium text-foreground/70">
                                                Stopped
                                            </span>
                                        {/if}

                                        {#if msg.attachedContext}
                                            <span class="rounded-full border border-border bg-muted/40 px-2 py-0.5">
                                                Live context attached
                                            </span>
                                        {/if}

                                        {#if msg.model}
                                            <span class="font-mono">
                                                {msg.model}{msg.latencyMs ? ` · ${msg.latencyMs} ms` : ''}
                                            </span>
                                        {/if}
                                    </div>
                                {/if}
                            </div>
                        </div>
                    {/if}
                {/each}
            {/if}

            {#if chat.error}
                <div class="flex items-center justify-between gap-3 rounded-xl border border-red-500/30 bg-red-500/10 p-3 text-xs text-red-700 dark:text-red-300">
                    <span class="min-w-0 flex-1 break-words">{chat.error}</span>
                    {#if chat.lastFailedPrompt}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onclick={() => chat.lastFailedPrompt && handleSend(chat.lastFailedPrompt)}
                        >
                            Retry
                        </Button>
                    {/if}
                </div>
            {/if}
        </div>
    </div>

    {#if !isNearBottom && chat.messages.length > 0}
        <div class="pointer-events-none absolute inset-x-0 bottom-32 flex justify-center">
            <Button
                type="button"
                variant="secondary"
                size="sm"
                class="pointer-events-auto rounded-full border border-border shadow-md"
                onclick={scrollToBottom}
            >
                <ArrowDown class="mr-1 size-3.5" />
                Scroll to bottom
            </Button>
        </div>
    {/if}

    <!-- Floating Composer -->
    <div class="border-t border-border/60 bg-background px-4 pb-4 pt-2">
        <div class="mx-auto w-full max-w-[820px]">
            <div class="rounded-2xl border border-border bg-card p-2.5 shadow-sm transition focus-within:border-primary/60 focus-within:ring-2 focus-within:ring-primary/20">
                <textarea
                    bind:this={textareaEl}
                    bind:value={prompt}
                    oninput={resizeTextarea}
                    onkeydown={handleKeydown}
                    rows={1}
                    placeholder="Ask about OLTs, offline ONUs, optical signals, or failed commands…"
                    class="max-h-42 w-full resize-none bg-transparent px-1.5 py-1 text-sm outline-none placeholder:text-muted-foreground"
                    disabled={chat.streaming}
                ></textarea>

                <div class="mt-2 flex items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            class={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-medium transition ${
                                chat.includeContext
                                    ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                    : 'border-border bg-muted/40 text-muted-foreground'
                            }`}
                            onclick={() => (chat.includeContext = !chat.includeContext)}
                        >
                            <Radio class="size-3" />
                            <span>Live context {chat.includeContext ? 'ON' : 'OFF'}</span>
                        </button>
                        <span class="hidden text-[11px] text-muted-foreground sm:inline">
                            Enter to send · Shift+Enter for newline
                        </span>
                    </div>

                    {#if chat.streaming}
                        <Button
                            type="button"
                            variant="destructive"
                            size="icon"
                            class="size-8 rounded-full"
                            onclick={stopStream}
                            title="Stop generating"
                        >
                            <Square class="size-3.5 fill-current" />
                        </Button>
                    {:else}
                        <Button
                            type="button"
                            size="icon"
                            class="size-8 rounded-full"
                            disabled={prompt.trim() === ''}
                            onclick={() => handleSend()}
                            title="Send message"
                        >
                            <ArrowUp class="size-4" />
                        </Button>
                    {/if}
                </div>
            </div>
        </div>
    </div>
</div>
