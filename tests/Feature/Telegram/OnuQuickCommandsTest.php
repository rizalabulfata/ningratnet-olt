<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Jobs\RunQuickCekOnuJob;
use App\Jobs\RunQuickListOnuJob;
use App\Jobs\RunQuickRestartOnuJob;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Services\Telegram\DeviceRateLimiter;
use App\Services\Telegram\OnuNameResolver;
use App\Services\Telegram\TelegramAccessGuard;
use App\Telegram\Formatters\OnuDetailFormatter;
use App\Telegram\Formatters\OnuListFormatter;
use App\Telegram\Formatters\OnuRestartFormatter;
use App\Telegram\Formatters\OpticalReadingValidator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Queue;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;

function quickCmdUpdate(Nutgram $bot, int $telegramId, string $text): Update
{
    $payload = json_decode(json_encode([
        'update_id' => random_int(1000, 99999),
        'message' => [
            'message_id' => 50,
            'date' => time(),
            'chat' => ['id' => $telegramId, 'type' => 'private'],
            'from' => ['id' => $telegramId, 'is_bot' => false, 'first_name' => 'Tech'],
            'text' => $text,
        ],
    ], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

    return $bot->getContainer()->get(Hydrator::class)->hydrate($payload, Update::class);
}

test('OnuNameResolver resolves exact, prefix, contains, ambiguous, NA, and out-of-scope ONUs', function () {
    $olt1 = Device::factory()->create(['name' => 'OLT-1']);
    $olt2 = Device::factory()->create(['name' => 'OLT-OUT-OF-SCOPE']);

    $user = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 910001]);
    $user->devices()->attach([$olt1->id]);

    OnuInventory::create([
        'device_id' => $olt1->id,
        'onu_id' => '0/2:3',
        'pon_port' => '0/2',
        'mac' => '94:BF:80:0F:04:90',
        'name' => 'MatrialGubug',
        'status' => 'Online',
        'synced_at' => Date::now(),
    ]);
    OnuInventory::create([
        'device_id' => $olt1->id,
        'onu_id' => '0/2:4',
        'pon_port' => '0/2',
        'name' => 'Warung Kopi',
        'status' => 'Online',
        'synced_at' => Date::now(),
    ]);
    OnuInventory::create([
        'device_id' => $olt1->id,
        'onu_id' => '0/2:5',
        'pon_port' => '0/2',
        'name' => 'Warung Makan',
        'status' => 'Online',
        'synced_at' => Date::now(),
    ]);
    OnuInventory::create([
        'device_id' => $olt1->id,
        'onu_id' => '0/2:6',
        'pon_port' => '0/2',
        'name' => 'NA',
        'status' => 'Online',
        'synced_at' => Date::now(),
    ]);
    OnuInventory::create([
        'device_id' => $olt2->id,
        'onu_id' => '0/1:1',
        'pon_port' => '0/1',
        'name' => 'SecretCustomer',
        'status' => 'Online',
        'synced_at' => Date::now(),
    ]);

    $resolver = new OnuNameResolver;

    expect($resolver->resolve($user, '  matrialgubug  ')['status'])->toBe('matched')
        ->and($resolver->resolve($user, 'Warung')['status'])->toBe('ambiguous')
        ->and($resolver->resolve($user, 'NA')['status'])->toBe('na_ambiguous')
        ->and($resolver->resolve($user, 'SecretCustomer')['status'])->toBe('not_found')
        ->and($resolver->resolve($user, 'MatrialGubugX')['suggestions'])->toContain('MatrialGubug');
});

test('OpticalReadingValidator rejects implausible readings and marks weak signal', function () {
    Setting::set('bot.rx_warn_threshold_dbm', -27);

    expect(OpticalReadingValidator::isPlausible(0.65))->toBeFalse()
        ->and(OpticalReadingValidator::isPlausible(-41.0))->toBeFalse()
        ->and(OpticalReadingValidator::isPlausible(-20.60))->toBeTrue()
        ->and(OpticalReadingValidator::formatPower(0.65))->toBe('N/A ⚠️')
        ->and(OpticalReadingValidator::formatPower(-28.50, 'dbm', true))->toBe('-28.50dbm ⚠️')
        ->and(OpticalReadingValidator::formatPower(-20.60, ' dbm', true))->toBe('-20.60 dbm');
});

test('formatters render exact plain text layout and handle special characters', function () {
    $device = Device::factory()->create(['name' => 'OLT-1']);
    $inv = OnuInventory::create([
        'device_id' => $device->id,
        'onu_id' => '0/2:3',
        'pon_port' => '0/2',
        'mac' => '94:BF:80:0F:04:90',
        'name' => 'A_B*C[1]<x>',
        'status' => 'Online',
        'rx_power' => -15.67,
        'tx_power' => 2.44,
    ]);

    $detail = (new OnuDetailFormatter)->format(
        inventory: $inv,
        optical: new OpticalInfo(rxPower: -15.67, txPower: 2.44, temperature: 50.0),
        liveStatus: 'Online',
        extra: ['online_time' => '2024-05-11 23:04:12'],
    );

    expect($detail)->toBe(implode("\n", [
        'OLT: OLT-1',
        'Port: 0/2:3',
        'Nama: A_B*C[1]<x>',
        'Status: Online ✅',
        'Rx Power: -15.67dbm',
        'Tx Power: 2.44dbm',
        'Mac Address: 94:BF:80:0F:04:90',
        'Temperture: 50.00°C',
        'Online Time: 2024-05-11 23:04:12',
    ]));

    $restart = (new OnuRestartFormatter)->formatSuccess($inv);
    expect($restart)->toBe("Port: 0/2:3\nNama: A_B*C[1]<x>\nStatus: Restart Berhasil ✅");

    $list = (new OnuListFormatter)->formatPage(
        oltName: 'OLT-1',
        portLabel: '0/2',
        items: [['id' => '0/2:3', 'name' => null, 'status' => 'Up', 'rx_power' => -20.6]],
        page: 1,
        pageSize: 25,
        totalCount: 1,
        offlineCount: 0,
    );
    expect($list)->toContain("1. Nama: NA\nStatus: Up\nRedaman: -20.60 dbm");
});

test('/cek onu dispatches RunQuickCekOnuJob for matched ONU', function () {
    Queue::fake();

    $olt = Device::factory()->create(['name' => 'OLT-1']);
    $user = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 910002]);
    $user->devices()->attach([$olt->id]);

    $inv = OnuInventory::create([
        'device_id' => $olt->id,
        'onu_id' => '0/2:3',
        'pon_port' => '0/2',
        'name' => 'MatrialGubug',
        'status' => 'Online',
        'synced_at' => Date::now(),
    ]);

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(quickCmdUpdate($bot, $user->telegram_id, '/cek onu MatrialGubug'))->reply();

    Queue::assertPushedOn('telnet-interactive', RunQuickCekOnuJob::class, function (RunQuickCekOnuJob $job) use ($inv): bool {
        return $job->inventoryId === $inv->id;
    });
});

test('/restart onu enforces technician role, confirmation, and cooldown', function () {
    Queue::fake();

    $olt = Device::factory()->create(['name' => 'OLT-1']);
    $viewer = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 910003]);
    $tech = TelegramUser::factory()->technician()->active()->create(['telegram_id' => 910004]);
    $viewer->devices()->attach([$olt->id]);
    $tech->devices()->attach([$olt->id]);

    $inv = OnuInventory::create([
        'device_id' => $olt->id,
        'onu_id' => '0/2:3',
        'pon_port' => '0/2',
        'name' => 'MatrialGubug',
        'status' => 'Online',
        'synced_at' => Date::now(),
    ]);

    // Viewer denied
    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(quickCmdUpdate($bot, $viewer->telegram_id, '/restart onu MatrialGubug'))->reply();
    Queue::assertNothingPushed();

    // Tech with confirmation OFF -> dispatches immediately
    Setting::set('bot.restart_confirmation', false);
    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(quickCmdUpdate($bot, $tech->telegram_id, '/restart onu MatrialGubug'))->reply();
    Queue::assertPushedOn('telnet-interactive', RunQuickRestartOnuJob::class);

    // Cooldown active -> refuses second restart
    Cache::put("tg:restart_cd:{$inv->id}", time() + 45, 45);
    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(quickCmdUpdate($bot, $tech->telegram_id, '/restart onu MatrialGubug'))->reply()
        ->assertReplyText('ONU baru saja di-restart, coba lagi dalam 45 detik.');
});

test('/list onu dispatches RunQuickListOnuJob and paginates', function () {
    Queue::fake();

    $olt = Device::factory()->create(['name' => 'OLT-1']);
    $user = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 910005]);
    $user->devices()->attach([$olt->id]);

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(quickCmdUpdate($bot, $user->telegram_id, '/list onu OLT-1 0/2'))->reply();

    Queue::assertPushedOn('telnet-interactive', RunQuickListOnuJob::class, function (RunQuickListOnuJob $job) use ($olt): bool {
        return $job->deviceId === $olt->id && $job->port === '0/2' && $job->page === 1;
    });
});

test('RunQuickRestartOnuJob treats ActionResult failure as restart failure and does not set cooldown', function () {
    $olt = Device::factory()->create(['name' => 'OLT-1']);
    $tech = TelegramUser::factory()->technician()->active()->create(['telegram_id' => 910006]);
    $tech->devices()->attach([$olt->id]);

    $inv = OnuInventory::create([
        'device_id' => $olt->id,
        'onu_id' => '0/2:3',
        'pon_port' => '0/2',
        'name' => 'MatrialGubug',
        'status' => 'Online',
        'synced_at' => Date::now(),
    ]);

    $actionService = Mockery::mock(ActionService::class);
    $actionService->shouldReceive('run')
        ->once()
        ->andReturn(new ActionResult(
            action: ActionKey::OnuReboot,
            success: false,
            error: 'Device reported write command failure.',
        ));

    $bot = Nutgram::fake();

    $job = new RunQuickRestartOnuJob(
        chatId: $tech->telegram_id,
        messageId: 77,
        telegramUserId: $tech->id,
        inventoryId: $inv->id,
    );

    $job->handle(
        actionService: $actionService,
        guard: app(TelegramAccessGuard::class),
        deviceLimiter: app(DeviceRateLimiter::class),
        formatter: app(OnuRestartFormatter::class),
        bot: $bot,
    );

    expect(Cache::has("tg:restart_cd:{$inv->id}"))->toBeFalse();
});
