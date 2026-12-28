<?php

namespace App\Enums;

enum AiProvider: string
{
    case OpenAi = 'openai';
    case Anthropic = 'anthropic';
    case Gemini = 'gemini';
    case Ollama = 'ollama';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::OpenAi => 'OpenAI',
            self::Anthropic => 'Anthropic',
            self::Gemini => 'Google Gemini',
            self::Ollama => 'Ollama (Local)',
            self::Custom => 'Custom OpenAI-Compatible',
        };
    }

    public function defaultBaseUrl(): string
    {
        return match ($this) {
            self::OpenAi => 'https://api.openai.com/v1',
            self::Anthropic => 'https://api.anthropic.com/v1',
            self::Gemini => 'https://generativelanguage.googleapis.com/v1beta',
            self::Ollama => 'http://127.0.0.1:11434/v1',
            self::Custom => '',
        };
    }

    public function defaultModel(): string
    {
        return match ($this) {
            self::OpenAi => 'gpt-4.1-mini',
            self::Anthropic => 'claude-sonnet-4-20250514',
            self::Gemini => 'gemini-3.5-flash-lite',
            self::Ollama => 'llama3.2',
            self::Custom => '',
        };
    }

    /**
     * @return list<string>
     */
    public function presetModels(): array
    {
        return match ($this) {
            self::OpenAi => ['gpt-4.1-mini', 'gpt-4.1', 'gpt-5-mini', 'gpt-5', 'o4-mini'],
            self::Anthropic => ['claude-sonnet-4-20250514', 'claude-3-7-sonnet-latest', 'claude-3-5-haiku-latest'],
            self::Gemini => ['gemini-3.5-flash-lite', 'gemini-3.5-flash', 'gemini-flash-latest', 'gemini-pro-latest', 'gemini-4-helium', 'gemini-4-hydrogen'],
            self::Ollama => ['llama3.2', 'qwen2.5', 'deepseek-r1'],
            self::Custom => [],
        };
    }

    public function requiresApiKey(): bool
    {
        return match ($this) {
            self::OpenAi, self::Anthropic, self::Gemini => true,
            self::Ollama, self::Custom => false,
        };
    }

    public function retiredModelSuggestion(string $model): ?string
    {
        $normalized = strtolower(trim($model));

        if ($normalized === '') {
            return null;
        }

        $retired = [
            'gpt-3.5-turbo-0301' => 'gpt-4.1-mini',
            'gpt-4-0314' => 'gpt-4.1',
            'gpt-4-32k' => 'gpt-4.1',
            'gpt-4-32k-0314' => 'gpt-4.1',
            'gpt-4-preview' => 'gpt-4.1',
            'text-davinci-003' => 'gpt-4.1-mini',
            'claude-2' => 'claude-sonnet-4-20250514',
            'claude-2.0' => 'claude-sonnet-4-20250514',
            'claude-2.1' => 'claude-sonnet-4-20250514',
            'claude-instant-1.2' => 'claude-3-5-haiku-latest',
            'claude-3-sonnet-20240229' => 'claude-sonnet-4-20250514',
            'claude-3-opus-20240229' => 'claude-sonnet-4-20250514',
            'gemini-1.0-pro' => 'gemini-2.5-flash',
            'gemini-pro' => 'gemini-2.5-flash',
            'gemini-1.5-flash-001' => 'gemini-2.5-flash',
        ];

        return $retired[$normalized] ?? null;
    }

    public function isOpenAiReasoningModel(string $model): bool
    {
        $normalized = strtolower(trim($model));

        return str_starts_with($normalized, 'o1')
            || str_starts_with($normalized, 'o3')
            || str_starts_with($normalized, 'o4')
            || str_starts_with($normalized, 'gpt-5');
    }

    /**
     * @return list<array{value: string, label: string, default_base_url: string, default_model: string, preset_models: list<string>, requires_api_key: bool}>
     */
    public static function options(): array
    {
        return array_map(static fn (self $provider): array => [
            'value' => $provider->value,
            'label' => $provider->label(),
            'default_base_url' => $provider->defaultBaseUrl(),
            'default_model' => $provider->defaultModel(),
            'preset_models' => $provider->presetModels(),
            'requires_api_key' => $provider->requiresApiKey(),
        ], self::cases());
    }
}
