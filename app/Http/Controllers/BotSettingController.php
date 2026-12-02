<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\Telegram\BotTokenResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class BotSettingController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('bot-settings/Index', [
            'settings' => [
                'has_token' => Setting::get('bot.token') !== null,
                'webhook_url' => Setting::get('bot.webhook_url', ''),
                'webhook_secret' => Setting::get('bot.webhook_secret') !== null,
                'rate_limit_per_user' => (int) Setting::get('bot.rate_limit_per_user', 20),
                'rate_limit_per_device' => (int) Setting::get('bot.rate_limit_per_device', 30),
                'rate_limit_window_seconds' => (int) Setting::get('bot.rate_limit_window_seconds', 60),
                'welcome_message' => (string) Setting::get('bot.welcome_message', ''),
                'maintenance_mode' => (bool) Setting::get('bot.maintenance_mode', false),
                'language' => (string) Setting::get('bot.language', 'id'),
                'restart_confirmation' => (bool) Setting::get('bot.restart_confirmation', true),
                'restart_cooldown_seconds' => (int) Setting::get('bot.restart_cooldown_seconds', 60),
                'restart_notify_group_id' => (string) Setting::get('bot.restart_notify_group_id', ''),
                'list_page_size' => (int) Setting::get('bot.list_page_size', 25),
                'rx_warn_threshold_dbm' => (float) Setting::get('bot.rx_warn_threshold_dbm', -27),
                'inventory_stale_minutes' => (int) Setting::get('bot.inventory_stale_minutes', 30),
                'password_reset_channels' => (string) Setting::get('auth.password_reset_channels', 'both'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bot_token' => ['nullable', 'string', 'regex:/^\d+:[A-Za-z0-9_-]{35,}$/'],
            'webhook_url' => ['nullable', 'string', 'url', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'min:8', 'max:256'],
            'rate_limit_per_user' => ['required', 'integer', 'min:1', 'max:1000'],
            'rate_limit_per_device' => ['required', 'integer', 'min:1', 'max:1000'],
            'rate_limit_window_seconds' => ['required', 'integer', 'min:1', 'max:3600'],
            'welcome_message' => ['nullable', 'string', 'max:4000'],
            'maintenance_mode' => ['required', 'boolean'],
            'language' => ['nullable', 'string', 'in:id,en'],
            'restart_confirmation' => ['nullable', 'boolean'],
            'restart_cooldown_seconds' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'restart_notify_group_id' => ['nullable', 'string', 'max:64'],
            'list_page_size' => ['nullable', 'integer', 'min:5', 'max:100'],
            'rx_warn_threshold_dbm' => ['nullable', 'numeric', 'min:-40', 'max:0'],
            'inventory_stale_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'password_reset_channels' => ['nullable', 'string', 'in:both,email,telegram'],
        ]);

        if (isset($data['bot_token']) && $data['bot_token'] !== '') {
            Setting::set('bot.token', $data['bot_token'], true);
        }

        if (isset($data['webhook_url'])) {
            Setting::set('bot.webhook_url', $data['webhook_url'] !== '' ? $data['webhook_url'] : null);
        }

        if (isset($data['webhook_secret']) && $data['webhook_secret'] !== '') {
            Setting::set('bot.webhook_secret', $data['webhook_secret'], true);
        }

        Setting::set('bot.rate_limit_per_user', (int) $data['rate_limit_per_user']);
        Setting::set('bot.rate_limit_per_device', (int) $data['rate_limit_per_device']);
        Setting::set('bot.rate_limit_window_seconds', (int) $data['rate_limit_window_seconds']);
        Setting::set('bot.welcome_message', $data['welcome_message'] ?? '');
        Setting::set('bot.maintenance_mode', (bool) $data['maintenance_mode']);

        if (isset($data['language'])) {
            Setting::set('bot.language', $data['language']);
        }
        if (array_key_exists('restart_confirmation', $data)) {
            Setting::set('bot.restart_confirmation', (bool) $data['restart_confirmation']);
        }
        if (isset($data['restart_cooldown_seconds'])) {
            Setting::set('bot.restart_cooldown_seconds', (int) $data['restart_cooldown_seconds']);
        }
        if (array_key_exists('restart_notify_group_id', $data)) {
            Setting::set('bot.restart_notify_group_id', (string) ($data['restart_notify_group_id'] ?? ''));
        }
        if (isset($data['list_page_size'])) {
            Setting::set('bot.list_page_size', (int) $data['list_page_size']);
        }
        if (isset($data['password_reset_channels'])) {
            Setting::set('auth.password_reset_channels', $data['password_reset_channels']);
        }
        if (isset($data['rx_warn_threshold_dbm'])) {
            Setting::set('bot.rx_warn_threshold_dbm', (float) $data['rx_warn_threshold_dbm']);
        }
        if (isset($data['inventory_stale_minutes'])) {
            Setting::set('bot.inventory_stale_minutes', (int) $data['inventory_stale_minutes']);
        }

        return back()->with('toast', ['type' => 'success', 'message' => 'Bot settings saved.']);
    }

    public function testWebhook(Request $request, BotTokenResolver $tokenResolver): JsonResponse
    {
        $token = $tokenResolver->resolveToken();

        if ($token === null || $token === '') {
            return response()->json([
                'ok' => false,
                'last_error_message' => 'Bot token is not configured.',
            ]);
        }

        $webhookUrl = (string) Setting::get('bot.webhook_url', '');
        if ($webhookUrl === '') {
            return response()->json([
                'ok' => false,
                'last_error_message' => 'Webhook URL is not configured.',
            ]);
        }

        try {
            $response = Http::timeout(10)->get("https://api.telegram.org/bot{$token}/getWebhookInfo");
            $body = $response->json();
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'last_error_message' => $e->getMessage(),
            ]);
        }

        $apiOk = (bool) ($body['ok'] ?? false);
        $registeredUrl = (string) ($body['result']['url'] ?? '');
        $lastError = $body['result']['last_error_message'] ?? $body['description'] ?? null;

        if ($apiOk && $registeredUrl === '') {
            $lastError = 'No webhook URL is currently registered with Telegram. Run php artisan telegram:webhook:set.';
        }

        return response()->json([
            'ok' => $apiOk && $registeredUrl !== '',
            'url' => $registeredUrl,
            'pending_update_count' => $body['result']['pending_update_count'] ?? 0,
            'last_error_message' => $lastError,
        ]);
    }
}
