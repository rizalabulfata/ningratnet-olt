<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    /**
     * Allowed visual themes.
     *
     * @var list<string>
     */
    public const VALID_THEMES = [
        'default',
        'noc-emerald',
        'midnight-telemetry',
    ];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        View::share('appearance', $request->cookie('appearance') ?? 'system');
        View::share('theme', $this->resolveTheme($request));

        return $next($request);
    }

    protected function resolveTheme(Request $request): string
    {
        $candidate = $request->cookie('theme');

        if (! is_string($candidate)) {
            $candidate = $this->extractRawCookie($request, 'theme');
        }

        return is_string($candidate) && in_array($candidate, self::VALID_THEMES, true)
            ? $candidate
            : 'default';
    }

    protected function extractRawCookie(Request $request, string $name): ?string
    {
        $header = $request->header('cookie');

        if (! is_string($header) || $header === '') {
            return null;
        }

        foreach (explode(';', $header) as $pair) {
            [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, null);

            if ($key === $name && is_string($value)) {
                return urldecode($value);
            }
        }

        return null;
    }
}
