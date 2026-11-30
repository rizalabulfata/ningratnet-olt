<?php

use App\Domain\Olt\ActionKey;
use App\Jobs\ExecuteBotDeviceActionJob;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\TelegramUser;
use GuzzleHttp\Psr7\Request;
use Illuminate\Support\Facades\Queue;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;

function deviceCmdUpdate(Nutgram $bot, int $telegramId, string $text): Update
{
    $payload = json_decode(json_encode([
        'update_id' => random_int(1000, 99999),
        'message' => [
            'message_id' => 30,
            'date' => time(),
            'chat' => ['id' => $telegramId, 'type' => 'private'],
            'from' => ['id' => $telegramId, 'is_bot' => false, 'first_name' => 'Tech'],
            'text' => $text,
        ],
    ], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

    return $bot->getContainer()->get(Hydrator::class)->hydrate($payload, Update::class);
}

test('/ports and /alarms dispatch jobs for accessible devices', function () {
    Queue::fake();

    $switch = Device::factory()->create(['name' => 'SW-CORE-01']);
    $olt = Device::factory()->create(['name' => 'OLT-CORE-01']);
    $user = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 883001]);
    $user->devices()->attach([$switch->id, $olt->id]);

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(deviceCmdUpdate($bot, $user->telegram_id, '/ports SW-CORE-01'))->reply();

    Queue::assertPushedOn('telnet-interactive', ExecuteBotDeviceActionJob::class, function (ExecuteBotDeviceActionJob $job) use ($switch): bool {
        return $job->deviceId === $switch->id && $job->actionKey === ActionKey::PortList->value;
    });

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(deviceCmdUpdate($bot, $user->telegram_id, '/alarms OLT-CORE-01'))->reply();

    Queue::assertPushedOn('telnet-interactive', ExecuteBotDeviceActionJob::class, function (ExecuteBotDeviceActionJob $job) use ($olt): bool {
        return $job->deviceId === $olt->id && $job->actionKey === ActionKey::DeviceAlarms->value;
    });
});

test('unsupported action returns clear not supported message', function () {
    $profile = CommandProfile::factory()->create();
    $device = Device::factory()->create(['name' => 'SW-EMPTY', 'command_profile_id' => $profile->id]);
    $user = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 883002]);
    $user->devices()->attach($device->id);

    $job = new ExecuteBotDeviceActionJob(
        chatId: 883002,
        messageId: 44,
        telegramUserId: $user->id,
        deviceId: $device->id,
        actionKey: ActionKey::PortList->value,
    );

    $bot = Nutgram::fake();
    app()->call([$job, 'handle'], ['bot' => $bot]);

    $bot->assertRaw(fn (Request $request): bool => str_contains((string) $request->getBody(), 'is not supported on'));
});
