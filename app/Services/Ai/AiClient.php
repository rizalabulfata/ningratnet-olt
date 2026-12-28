<?php

namespace App\Services\Ai;

use App\Enums\AiProvider;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class AiClient
{
    public const int CONNECT_TIMEOUT_SECONDS = 10;

    public const int READ_TIMEOUT_SECONDS = 300;

    /**
     * @param  array{
     *     provider: AiProvider,
     *     base_url: string,
     *     origin: string,
     *     model: string,
     *     api_key: ?string,
     *     temperature: float,
     *     max_tokens: int,
     *     system_prompt: string,
     *     include_context: bool,
     * }  $config
     * @param  list<array{role: string, content: string}>  $messages
     * @param  callable(array<string, mixed>): void  $onEvent
     */
    public function streamChat(array $config, array $messages, callable $onEvent): void
    {
        $start = hrtime(true);
        $provider = $config['provider'];
        $url = $this->endpointUrl($provider, $config['base_url'], $config['model'], stream: true);
        $headers = $this->buildHeaders($provider, $config['api_key'], stream: true);
        $body = $this->buildRequestBody($config, $messages, stream: true);

        $response = Http::withHeaders($headers)
            ->withOptions([
                'stream' => true,
                'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS,
                'timeout' => self::READ_TIMEOUT_SECONDS,
                'read_timeout' => self::READ_TIMEOUT_SECONDS,
            ])
            ->post($url, $body);

        if (! $response->successful()) {
            $snippet = $this->truncateUtf8($response->body(), 500);
            throw new RuntimeException("Provider returned HTTP {$response->status()}: {$snippet}");
        }

        $contentType = strtolower((string) $response->header('Content-Type'));
        $finishReason = null;
        $emittedText = false;

        if (str_contains($contentType, 'application/json')) {
            $json = $response->json();

            if (! is_array($json)) {
                throw new RuntimeException('Provider returned an invalid JSON response.');
            }

            $parsed = $this->parseNonStreamResponse($provider, $json);

            if ($parsed['reasoning'] !== '') {
                $onEvent(['type' => 'reasoning', 'text' => $parsed['reasoning']]);
            }

            if ($parsed['text'] !== '') {
                $emittedText = true;
                $onEvent(['type' => 'delta', 'text' => $parsed['text']]);
            }

            $finishReason = $parsed['finish_reason'];
        } else {
            $stream = $response->toPsrResponse()->getBody();
            $sse = new SseByteBuffer;

            while (! $stream->eof()) {
                $chunk = $stream->read(4096);

                if ($chunk === '') {
                    continue;
                }

                foreach ($sse->push($chunk) as $payload) {
                    $parsed = $this->parseSsePayload($provider, $payload);

                    if ($parsed === null) {
                        continue;
                    }

                    if ($parsed['error'] !== null) {
                        $onEvent(['type' => 'error', 'message' => $parsed['error']]);

                        return;
                    }

                    if ($parsed['reasoning'] !== '') {
                        $onEvent(['type' => 'reasoning', 'text' => $parsed['reasoning']]);
                    }

                    if ($parsed['text'] !== '') {
                        $emittedText = true;
                        $onEvent(['type' => 'delta', 'text' => $parsed['text']]);
                    }

                    if ($parsed['finish_reason'] !== null) {
                        $finishReason = $parsed['finish_reason'];
                    }
                }
            }

            foreach ($sse->finish() as $payload) {
                $parsed = $this->parseSsePayload($provider, $payload);

                if ($parsed === null) {
                    continue;
                }

                if ($parsed['error'] !== null) {
                    $onEvent(['type' => 'error', 'message' => $parsed['error']]);

                    return;
                }

                if ($parsed['reasoning'] !== '') {
                    $onEvent(['type' => 'reasoning', 'text' => $parsed['reasoning']]);
                }

                if ($parsed['text'] !== '') {
                    $emittedText = true;
                    $onEvent(['type' => 'delta', 'text' => $parsed['text']]);
                }

                if ($parsed['finish_reason'] !== null) {
                    $finishReason = $parsed['finish_reason'];
                }
            }
        }

        if (! $emittedText) {
            $reasonMsg = match ($finishReason) {
                'content_filter', 'refusal', 'SAFETY' => 'The provider refused or blocked this response.',
                'length', 'max_tokens', 'MAX_TOKENS' => 'The provider reached the token limit before emitting text.',
                default => 'The provider returned an empty response.',
            };
            $onEvent(['type' => 'error', 'message' => $reasonMsg]);

            return;
        }

        $latencyMs = (int) round((hrtime(true) - $start) / 1_000_000);
        $onEvent([
            'type' => 'done',
            'model' => $config['model'],
            'latencyMs' => $latencyMs,
            'finishReason' => $finishReason,
        ]);
    }

    /**
     * @param  array{
     *     provider: AiProvider,
     *     base_url: string,
     *     origin: string,
     *     model: string,
     *     api_key: ?string,
     *     temperature: float,
     *     max_tokens: int,
     *     system_prompt: string,
     *     include_context: bool,
     * }  $config
     * @return array{ok: bool, model: string, latency_ms: int, message: string}
     */
    public function testConnection(array $config): array
    {
        $start = hrtime(true);
        $provider = $config['provider'];
        $testConfig = $config;
        $testConfig['max_tokens'] = max(512, $config['max_tokens']);
        $testConfig['system_prompt'] = 'Reply with OK.';

        $url = $this->endpointUrl($provider, $testConfig['base_url'], $testConfig['model'], stream: false);
        $headers = $this->buildHeaders($provider, $testConfig['api_key'], stream: false);
        $body = $this->buildRequestBody($testConfig, [['role' => 'user', 'content' => 'Ping. Reply with OK.']], stream: false);

        try {
            $response = Http::withHeaders($headers)
                ->withOptions([
                    'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS,
                    'timeout' => 90,
                ])
                ->post($url, $body);

            $latencyMs = (int) round((hrtime(true) - $start) / 1_000_000);

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'model' => $config['model'],
                    'latency_ms' => $latencyMs,
                    'message' => "HTTP {$response->status()}: ".$this->truncateUtf8($response->body(), 300),
                ];
            }

            $json = $response->json();

            if (! is_array($json)) {
                return [
                    'ok' => false,
                    'model' => $config['model'],
                    'latency_ms' => $latencyMs,
                    'message' => 'Provider returned a non-JSON response.',
                ];
            }

            $parsed = $this->parseNonStreamResponse($provider, $json);
            $reply = trim($parsed['text']);

            if ($reply === '') {
                return [
                    'ok' => false,
                    'model' => $config['model'],
                    'latency_ms' => $latencyMs,
                    'message' => 'Provider responded with empty text (finish reason: '.($parsed['finish_reason'] ?? 'none').').',
                ];
            }

            return [
                'ok' => true,
                'model' => $config['model'],
                'latency_ms' => $latencyMs,
                'message' => 'Connection succeeded: '.$this->truncateUtf8($reply, 120),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'model' => $config['model'],
                'latency_ms' => (int) round((hrtime(true) - $start) / 1_000_000),
                'message' => $this->formatTransportError($e, $config['model']),
            ];
        }
    }

    /**
     * Export a chat transcript to clean Markdown, stripping system messages,
     * <think> blocks, and <app_live_context> blocks.
     *
     * @param  list<array{role: string, content: string}>  $messages
     */
    public function exportMarkdown(array $messages): string
    {
        $lines = [
            '# Ningrat OLT AI Transcript',
            '',
            '_Exported at '.now()->toIso8601String().'. Note: Domain telemetry (IPs, hostnames, ONU names) may appear in replies._',
            '',
        ];

        foreach ($messages as $message) {
            $role = strtolower(trim($message['role']));

            if ($role === 'system') {
                continue;
            }

            $content = $message['content'];
            $content = preg_replace('/<app_live_context>[\s\S]*?<\/app_live_context>/i', '', $content) ?? $content;
            $content = preg_replace('/<think>[\s\S]*?<\/think>/i', '', $content) ?? $content;
            $content = trim($content);

            if ($content === '') {
                continue;
            }

            $heading = $role === 'user' ? '## User' : '## Assistant';
            $lines[] = $heading;
            $lines[] = '';
            $lines[] = $content;
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array{
     *     provider: AiProvider,
     *     base_url: string,
     *     origin: string,
     *     model: string,
     *     api_key: ?string,
     *     temperature: float,
     *     max_tokens: int,
     *     system_prompt: string,
     *     include_context: bool,
     * }  $config
     * @param  list<array{role: string, content: string}>  $messages
     * @return array<string, mixed>
     */
    public function buildRequestBody(array $config, array $messages, bool $stream): array
    {
        $provider = $config['provider'];

        if ($provider === AiProvider::Anthropic) {
            $filtered = [];

            foreach ($messages as $msg) {
                if (in_array($msg['role'], ['user', 'assistant'], true)) {
                    $filtered[] = [
                        'role' => $msg['role'],
                        'content' => $msg['content'],
                    ];
                }
            }

            $body = [
                'model' => $config['model'],
                'max_tokens' => $config['max_tokens'],
                'messages' => $filtered,
                'stream' => $stream,
            ];

            if ($config['system_prompt'] !== '') {
                $body['system'] = $config['system_prompt'];
            }

            return $body;
        }

        if ($provider === AiProvider::Gemini) {
            $contents = [];

            foreach ($messages as $msg) {
                if (! in_array($msg['role'], ['user', 'assistant'], true)) {
                    continue;
                }

                $contents[] = [
                    'role' => $msg['role'] === 'assistant' ? 'model' : 'user',
                    'parts' => [['text' => $msg['content']]],
                ];
            }

            $body = [
                'contents' => $contents,
                'generationConfig' => [
                    'maxOutputTokens' => $config['max_tokens'],
                ],
            ];

            if ($config['system_prompt'] !== '') {
                $body['systemInstruction'] = [
                    'parts' => [['text' => $config['system_prompt']]],
                ];
            }

            return $body;
        }

        $openAiMessages = [];

        if ($config['system_prompt'] !== '') {
            $openAiMessages[] = ['role' => 'system', 'content' => $config['system_prompt']];
        }

        foreach ($messages as $msg) {
            if (in_array($msg['role'], ['user', 'assistant'], true)) {
                $openAiMessages[] = ['role' => $msg['role'], 'content' => $msg['content']];
            }
        }

        $body = [
            'model' => $config['model'],
            'messages' => $openAiMessages,
            'stream' => $stream,
        ];

        if ($provider === AiProvider::OpenAi) {
            $body['max_completion_tokens'] = $config['max_tokens'];

            if (! $provider->isOpenAiReasoningModel($config['model'])) {
                $body['temperature'] = $config['temperature'];
            }
        } else {
            $body['max_tokens'] = $config['max_tokens'];
            $body['temperature'] = $config['temperature'];
        }

        return $body;
    }

    /**
     * @return array{text: string, reasoning: string, finish_reason: ?string, error: ?string}|null
     */
    public function parseSsePayload(AiProvider $provider, string $payload): ?array
    {
        $trimmed = trim($payload);

        if ($trimmed === '' || $trimmed === '[DONE]') {
            return null;
        }

        $json = json_decode($trimmed, true);

        if (! is_array($json)) {
            return null;
        }

        if (isset($json['error']['message']) && is_string($json['error']['message'])) {
            return [
                'text' => '',
                'reasoning' => '',
                'finish_reason' => null,
                'error' => $json['error']['message'],
            ];
        }

        if ($provider === AiProvider::Anthropic) {
            $type = (string) ($json['type'] ?? '');

            if ($type === 'content_block_delta' && is_array($json['delta'] ?? null)) {
                $deltaType = (string) ($json['delta']['type'] ?? '');

                if ($deltaType === 'text_delta' && is_string($json['delta']['text'] ?? null)) {
                    return ['text' => $json['delta']['text'], 'reasoning' => '', 'finish_reason' => null, 'error' => null];
                }

                if ($deltaType === 'thinking_delta' && is_string($json['delta']['thinking'] ?? null)) {
                    return ['text' => '', 'reasoning' => $json['delta']['thinking'], 'finish_reason' => null, 'error' => null];
                }
            }

            if ($type === 'message_delta' && is_array($json['delta'] ?? null)) {
                $stopReason = isset($json['delta']['stop_reason']) && is_string($json['delta']['stop_reason'])
                    ? $json['delta']['stop_reason']
                    : null;

                return ['text' => '', 'reasoning' => '', 'finish_reason' => $stopReason, 'error' => null];
            }

            return null;
        }

        if ($provider === AiProvider::Gemini) {
            if (isset($json['promptFeedback']['blockReason']) && is_string($json['promptFeedback']['blockReason'])) {
                return [
                    'text' => '',
                    'reasoning' => '',
                    'finish_reason' => $json['promptFeedback']['blockReason'],
                    'error' => 'Gemini blocked the prompt: '.$json['promptFeedback']['blockReason'],
                ];
            }

            $candidate = is_array($json['candidates'][0] ?? null) ? $json['candidates'][0] : [];
            $parts = is_array($candidate['content']['parts'] ?? null) ? $candidate['content']['parts'] : [];
            $text = '';
            $reasoning = '';

            foreach ($parts as $part) {
                if (! is_array($part) || ! is_string($part['text'] ?? null)) {
                    continue;
                }

                if (($part['thought'] ?? false) === true) {
                    $reasoning .= $part['text'];
                } else {
                    $text .= $part['text'];
                }
            }

            $finishReason = isset($candidate['finishReason']) && is_string($candidate['finishReason'])
                ? $candidate['finishReason']
                : null;

            return ['text' => $text, 'reasoning' => $reasoning, 'finish_reason' => $finishReason, 'error' => null];
        }

        // OpenAI, Ollama, Custom OpenAI-compatible
        $choice = is_array($json['choices'][0] ?? null) ? $json['choices'][0] : [];
        $delta = is_array($choice['delta'] ?? null) ? $choice['delta'] : [];
        $text = is_string($delta['content'] ?? null) ? $delta['content'] : '';
        $reasoning = is_string($delta['reasoning_content'] ?? null) ? $delta['reasoning_content'] : '';

        if ($text === '' && is_string($delta['refusal'] ?? null)) {
            $text = $delta['refusal'];
        }

        $finishReason = isset($choice['finish_reason']) && is_string($choice['finish_reason'])
            ? $choice['finish_reason']
            : null;

        return ['text' => $text, 'reasoning' => $reasoning, 'finish_reason' => $finishReason, 'error' => null];
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array{text: string, reasoning: string, finish_reason: ?string}
     */
    public function parseNonStreamResponse(AiProvider $provider, array $json): array
    {
        if ($provider === AiProvider::Anthropic) {
            $blocks = is_array($json['content'] ?? null) ? $json['content'] : [];
            $textParts = [];
            $reasoningParts = [];

            foreach ($blocks as $block) {
                if (! is_array($block)) {
                    continue;
                }

                if (($block['type'] ?? '') === 'text' && is_string($block['text'] ?? null)) {
                    $textParts[] = $block['text'];
                } elseif (($block['type'] ?? '') === 'thinking' && is_string($block['thinking'] ?? null)) {
                    $reasoningParts[] = $block['thinking'];
                }
            }

            return [
                'text' => implode("\n", $textParts),
                'reasoning' => implode("\n", $reasoningParts),
                'finish_reason' => isset($json['stop_reason']) && is_string($json['stop_reason']) ? $json['stop_reason'] : null,
            ];
        }

        if ($provider === AiProvider::Gemini) {
            if (isset($json['promptFeedback']['blockReason']) && is_string($json['promptFeedback']['blockReason'])) {
                return [
                    'text' => '',
                    'reasoning' => '',
                    'finish_reason' => $json['promptFeedback']['blockReason'],
                ];
            }

            $candidate = is_array($json['candidates'][0] ?? null) ? $json['candidates'][0] : [];
            $parts = is_array($candidate['content']['parts'] ?? null) ? $candidate['content']['parts'] : [];
            $text = '';
            $reasoning = '';

            foreach ($parts as $part) {
                if (! is_array($part) || ! is_string($part['text'] ?? null)) {
                    continue;
                }

                if (($part['thought'] ?? false) === true) {
                    $reasoning .= $part['text'];
                } else {
                    $text .= $part['text'];
                }
            }

            return [
                'text' => $text,
                'reasoning' => $reasoning,
                'finish_reason' => isset($candidate['finishReason']) && is_string($candidate['finishReason']) ? $candidate['finishReason'] : null,
            ];
        }

        $choice = is_array($json['choices'][0] ?? null) ? $json['choices'][0] : [];
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];
        $text = is_string($message['content'] ?? null) ? $message['content'] : '';

        if ($text === '' && is_string($message['refusal'] ?? null)) {
            $text = $message['refusal'];
        }

        return [
            'text' => $text,
            'reasoning' => is_string($message['reasoning_content'] ?? null) ? $message['reasoning_content'] : '',
            'finish_reason' => isset($choice['finish_reason']) && is_string($choice['finish_reason']) ? $choice['finish_reason'] : null,
        ];
    }

    public function formatTransportError(Throwable $e, string $model = ''): string
    {
        $raw = $e->getMessage();
        $cleaned = preg_replace('/;\s*\[file\].*$/is', '', $raw) ?? $raw;
        $cleaned = preg_replace('/\s*\(see https?:\/\/[^\s)]+\)/i', '', $cleaned) ?? $cleaned;
        $cleaned = trim($cleaned);

        $lower = strtolower($cleaned);
        $isTimeoutOrAbortedStream = str_contains($lower, 'timed out')
            || str_contains($lower, 'curl error 28')
            || str_contains($lower, 'failed to open stream: http request failed');

        if ($isTimeoutOrAbortedStream) {
            $label = $model !== '' ? $model : 'the AI provider';

            return "Request to {$label} timed out or closed before responding. Heavy reasoning models can take 1–2+ minutes; try again or switch to a faster model (e.g., gemini-3.5-flash-lite).";
        }

        return $this->truncateUtf8($cleaned !== '' ? $cleaned : 'Request to the AI provider failed.', 300);
    }

    public function truncateUtf8(string $text, int $maxBytes): string
    {
        if (strlen($text) <= $maxBytes) {
            return $text;
        }

        return mb_strcut($text, 0, $maxBytes, 'UTF-8').'…';
    }

    private function endpointUrl(AiProvider $provider, string $baseUrl, string $model, bool $stream): string
    {
        $base = rtrim($baseUrl, '/');

        return match ($provider) {
            AiProvider::Anthropic => "{$base}/messages",
            AiProvider::Gemini => $stream
                ? "{$base}/models/".rawurlencode($model).':streamGenerateContent?alt=sse'
                : "{$base}/models/".rawurlencode($model).':generateContent',
            default => "{$base}/chat/completions",
        };
    }

    /**
     * @return array<string, string>
     */
    private function buildHeaders(AiProvider $provider, ?string $apiKey, bool $stream): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => $stream ? 'text/event-stream, application/json' : 'application/json',
        ];

        if ($provider === AiProvider::Anthropic) {
            $headers['anthropic-version'] = '2023-06-01';

            if ($apiKey !== null && $apiKey !== '') {
                $headers['x-api-key'] = $apiKey;
            }
        } elseif ($provider === AiProvider::Gemini) {
            if ($apiKey !== null && $apiKey !== '') {
                $headers['x-goog-api-key'] = $apiKey;
            }
        } elseif ($apiKey !== null && $apiKey !== '') {
            $headers['Authorization'] = "Bearer {$apiKey}";
        }

        return $headers;
    }
}
