<?php

namespace App\Domain\Olt\Templates;

use InvalidArgumentException;

class CommandTemplateRenderer
{
    private const string ALLOWLIST_PATTERN = '/^[A-Za-z0-9\/:._-]+$/';

    /**
     * @param  array<string, scalar|null>  $variables
     */
    public function render(string $template, array $variables = []): string
    {
        return preg_replace_callback('/\{([A-Za-z0-9_]+)\}/', function (array $matches) use ($variables): string {
            $key = $matches[1];

            if (! array_key_exists($key, $variables) || $variables[$key] === null || $variables[$key] === '') {
                throw new InvalidArgumentException("Missing required command variable '{$key}'.");
            }

            $value = (string) $variables[$key];

            if (preg_match(self::ALLOWLIST_PATTERN, $value) !== 1) {
                throw new InvalidArgumentException("Command variable '{$key}' contains disallowed characters.");
            }

            return $value;
        }, $template) ?? $template;
    }

    /**
     * @param  array<int, string>  $templates
     * @param  array<string, scalar|null>  $variables
     * @return array<int, string>
     */
    public function renderMany(array $templates, array $variables = []): array
    {
        return array_map(
            fn (string $template): string => $this->render($template, $variables),
            $templates,
        );
    }
}
