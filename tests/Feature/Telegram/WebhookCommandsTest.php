<?php

use App\Models\Setting;
use App\Services\Telegram\TelegramCommandRegistry;
use GuzzleHttp\Psr7\Response;
use SergiX44\Nutgram\Nutgram;

test('telegram webhook artisan commands set, check, and remove webhook against mocked client', function () {
    Setting::set('bot.webhook_secret', 'test-secret', encrypted: true);

    $bot = Nutgram::fake(responses: [
        new Response(200, [], json_encode(['ok' => true, 'result' => true], JSON_THROW_ON_ERROR)),
        new Response(200, [], json_encode(['ok' => true, 'result' => true], JSON_THROW_ON_ERROR)),
        new Response(200, [], json_encode([
            'ok' => true,
            'result' => [
                'url' => 'https://example.com/telegram/webhook',
                'has_custom_certificate' => false,
                'pending_update_count' => 2,
            ],
        ], JSON_THROW_ON_ERROR)),
        new Response(200, [], json_encode(['ok' => true, 'result' => true], JSON_THROW_ON_ERROR)),
    ]);

    app()->instance(Nutgram::class, $bot);

    $this->artisan('telegram:webhook:set', ['url' => 'https://example.com/telegram/webhook'])
        ->assertSuccessful();

    $this->artisan('telegram:webhook:status')
        ->expectsOutputToContain('https://example.com/telegram/webhook')
        ->assertSuccessful();

    $this->artisan('telegram:webhook:remove')
        ->assertSuccessful();
});

test('TelegramCommandRegistry filters disabled commands', function () {
    Setting::set('bot.disabled_commands', ['raw', 'reboot']);

    $commands = array_column(app(TelegramCommandRegistry::class)->enabledCommands(), 'command');

    expect($commands)->toContain('start', 'help', 'olts')
        ->not->toContain('raw', 'reboot');
});
