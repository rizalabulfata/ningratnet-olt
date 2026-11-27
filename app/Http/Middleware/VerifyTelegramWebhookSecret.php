<?php

namespace App\Http\Middleware;

use App\Services\Telegram\BotTokenResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTelegramWebhookSecret
{
    public function __construct(
        private readonly BotTokenResolver $tokenResolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $expected = $this->tokenResolver->resolveWebhookSecret();
        $provided = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if ($expected === null || $expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            abort(403, 'Invalid Telegram webhook secret.');
        }

        return $next($request);
    }
}
