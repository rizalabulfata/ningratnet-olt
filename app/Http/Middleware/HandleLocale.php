<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleLocale
{
    public const SUPPORTED = ['en', 'id'];

    public const DEFAULT_LOCALE = 'en';

    public static function resolve(Request $request): string
    {
        $candidates = [
            $request->hasSession() ? $request->session()->get('locale') : null,
            $request->cookie('locale'),
            config('app.locale'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && in_array($candidate, self::SUPPORTED, true)) {
                return $candidate;
            }
        }

        return self::DEFAULT_LOCALE;
    }

    public static function apply(Request $request): string
    {
        $locale = self::resolve($request);
        App::setLocale($locale);
        View::share('locale', $locale);

        return $locale;
    }

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        self::apply($request);

        return $next($request);
    }
}
