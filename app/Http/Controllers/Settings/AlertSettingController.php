<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Telegram\BotTokenResolver;
use App\Services\Telegram\TelegramErrorNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AlertSettingController extends Controller
{
    public function edit(BotTokenResolver $tokenResolver): Response
    {
        return Inertia::render('settings/Alerts', [
            'settings' => [
                'enabled' => (bool) Setting::get(TelegramErrorNotifier::SETTING_ENABLED, false),
                'telegram_chat_id' => (string) Setting::get(TelegramErrorNotifier::SETTING_CHAT_ID, ''),
                'notify_exceptions' => (bool) Setting::get(TelegramErrorNotifier::SETTING_NOTIFY_EXCEPTIONS, true),
                'notify_failed_actions' => (bool) Setting::get(TelegramErrorNotifier::SETTING_NOTIFY_FAILED_ACTIONS, true),
                'cooldown_seconds' => (int) Setting::get(TelegramErrorNotifier::SETTING_COOLDOWN_SECONDS, 300),
            ],
            'hasBotToken' => $tokenResolver->resolveToken() !== null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'telegram_chat_id' => [
                'nullable',
                'required_if:enabled,true',
                'string',
                'max:64',
                'regex:/^(-?\d+|@[A-Za-z0-9_]{5,})$/',
            ],
            'notify_exceptions' => ['required', 'boolean'],
            'notify_failed_actions' => ['required', 'boolean'],
            'cooldown_seconds' => ['required', 'integer', 'min:0', 'max:86400'],
        ], [
            'telegram_chat_id.required_if' => 'A Telegram chat or channel ID is required when alerts are enabled.',
            'telegram_chat_id.regex' => 'Enter a numeric Telegram chat/channel ID (e.g. -1001234567890) or @channel_username.',
        ]);

        Setting::set(TelegramErrorNotifier::SETTING_ENABLED, (bool) $data['enabled']);
        Setting::set(TelegramErrorNotifier::SETTING_CHAT_ID, trim((string) ($data['telegram_chat_id'] ?? '')));
        Setting::set(TelegramErrorNotifier::SETTING_NOTIFY_EXCEPTIONS, (bool) $data['notify_exceptions']);
        Setting::set(TelegramErrorNotifier::SETTING_NOTIFY_FAILED_ACTIONS, (bool) $data['notify_failed_actions']);
        Setting::set(TelegramErrorNotifier::SETTING_COOLDOWN_SECONDS, (int) $data['cooldown_seconds']);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Telegram alert settings saved.'),
        ]);

        return back();
    }

    public function test(Request $request, TelegramErrorNotifier $notifier): JsonResponse
    {
        $data = $request->validate([
            'telegram_chat_id' => [
                'nullable',
                'string',
                'max:64',
                'regex:/^(-?\d+|@[A-Za-z0-9_]{5,})$/',
            ],
        ], [
            'telegram_chat_id.regex' => 'Enter a numeric Telegram chat/channel ID (e.g. -1001234567890) or @channel_username.',
        ]);

        $result = $notifier->sendTestAlert(
            chatId: $data['telegram_chat_id'] ?? null,
            actor: $request->user(),
        );

        return response()->json($result);
    }
}
