<?php

use App\Domain\Olt\ActionKey;
use App\Jobs\ExecuteBotDeviceActionJob;
use App\Models\Device;
use App\Models\TelegramUser;
use Illuminate\Support\Facades\Queue;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;

function makeTextUpdate(Nutgram $bot, int $telegramId, string $text): Update
{
    $payload = json_decode(json_encode([
        'update_id' => random_int(1000, 99999),
        'message' => [
            'message_id' => 10,
            'date' => time(),
            'chat' => ['id' => $telegramId, 'type' => 'private'],
            'from' => ['id' => $telegramId, 'is_bot' => false, 'first_name' => 'Tech'],
            'text' => $text,
        ],
    ], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

    return $bot->getContainer()->get(Hydrator::class)->hydrate($payload, Update::class);
}

function makeCallbackUpdate(Nutgram $bot, int $telegramId, string $data): Update
{
    $payload = json_decode(json_encode([
        'update_id' => random_int(1000, 99999),
        'callback_query' => [
            'id' => 'cb-1',
            'chat_instance' => '123456',
            'from' => ['id' => $telegramId, 'is_bot' => false, 'first_name' => 'Tech'],
            'message' => [
                'message_id' => 55,
                'date' => time(),
                'chat' => ['id' => $telegramId, 'type' => 'private'],
                'text' => 'loading',
            ],
            'data' => $data,
        ],
    ], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

    return $bot->getContainer()->get(Hydrator::class)->hydrate($payload, Update::class);
}

test('/olt and /offline dispatch telnet jobs for accessible device and refresh forces fresh read', function () {
    Queue::fake();

    $device = Device::factory()->create(['name' => 'OLT-JKT-01']);
    $user = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 881001]);
    $user->devices()->attach($device->id);

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(makeTextUpdate($bot, $user->telegram_id, '/olt OLT-JKT-01'))->reply();

    Queue::assertPushedOn('telnet-interactive', ExecuteBotDeviceActionJob::class, function (ExecuteBotDeviceActionJob $job) use ($device): bool {
        return $job->deviceId === $device->id
            && $job->actionKey === ActionKey::DeviceInfo->value
            && $job->forceFresh === false
            && $job->withDeviceActionsKeyboard === true;
    });

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(makeTextUpdate($bot, $user->telegram_id, '/offline OLT-JKT-01'))->reply();

    Queue::assertPushedOn('telnet-interactive', ExecuteBotDeviceActionJob::class, function (ExecuteBotDeviceActionJob $job) use ($device): bool {
        return $job->deviceId === $device->id
            && $job->actionKey === ActionKey::OnuOffline->value;
    });

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(makeCallbackUpdate($bot, $user->telegram_id, "d:{$device->id}:ref"))->reply();

    Queue::assertPushedOn('telnet-interactive', ExecuteBotDeviceActionJob::class, function (ExecuteBotDeviceActionJob $job) use ($device): bool {
        return $job->deviceId === $device->id
            && $job->actionKey === ActionKey::DeviceInfo->value
            && $job->forceFresh === true;
    });
});
