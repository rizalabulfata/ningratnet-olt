<?php

use App\Models\CommandLog;
use App\Models\Device;
use App\Models\Setting;
use App\Models\TelegramUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('command_logs and settings tables exist with expected columns', function () {
    expect(Schema::hasTable('command_logs'))->toBeTrue()
        ->and(Schema::hasTable('settings'))->toBeTrue()
        ->and(Schema::hasColumns('command_logs', [
            'id',
            'actor_type',
            'actor_id',
            'device_id',
            'action_key',
            'command',
            'status',
            'duration_ms',
            'output',
            'error',
            'created_at',
        ]))->toBeTrue()
        ->and(Schema::hasColumns('settings', ['id', 'key', 'value', 'is_encrypted']))->toBeTrue();
});

test('command log resolves actor and device relations', function () {
    $telegramUser = TelegramUser::factory()->create();
    $device = Device::factory()->create();

    $log = CommandLog::factory()->create([
        'actor_type' => TelegramUser::class,
        'actor_id' => $telegramUser->id,
        'device_id' => $device->id,
    ]);

    expect($log->actor)->not->toBeNull()
        ->and($log->actor->is($telegramUser))->toBeTrue()
        ->and($log->device)->not->toBeNull()
        ->and($log->device->is($device))->toBeTrue();
});

test('setting helper gets, sets, encrypts, caches, and invalidates cache', function () {
    expect(Setting::get('bot.rate_limit', 20))->toBe(20);

    Setting::set('bot.rate_limit', 30);
    expect(Setting::get('bot.rate_limit'))->toBe(30)
        ->and(Cache::has('settings.bot.rate_limit'))->toBeTrue();

    Setting::set('bot.rate_limit', 50);
    expect(Cache::has('settings.bot.rate_limit'))->toBeFalse()
        ->and(Setting::get('bot.rate_limit'))->toBe(50);

    Setting::set('bot.token', '123456:ABC-SECRET', encrypted: true);
    $rawValue = DB::table('settings')->where('key', 'bot.token')->value('value');

    expect($rawValue)->not->toBe('123456:ABC-SECRET')
        ->and(Setting::get('bot.token'))->toBe('123456:ABC-SECRET');

    Setting::forget('bot.token');
    expect(Setting::get('bot.token'))->toBeNull();
});
