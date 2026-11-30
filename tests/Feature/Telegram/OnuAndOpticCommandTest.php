<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Drivers\OltDriver;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Jobs\ExecuteBotDeviceActionJob;
use App\Models\Device;
use App\Models\TelegramUser;
use GuzzleHttp\Psr7\Request;
use Illuminate\Support\Facades\Queue;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;

function onuUpdate(Nutgram $bot, int $telegramId, string $text): Update
{
    $payload = json_decode(json_encode([
        'update_id' => random_int(1000, 99999),
        'message' => [
            'message_id' => 20,
            'date' => time(),
            'chat' => ['id' => $telegramId, 'type' => 'private'],
            'from' => ['id' => $telegramId, 'is_bot' => false, 'first_name' => 'Tech'],
            'text' => $text,
        ],
    ], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

    return $bot->getContainer()->get(Hydrator::class)->hydrate($payload, Update::class);
}

test('/onustatus and /optic parse arguments and dispatch telnet jobs', function () {
    Queue::fake();

    $device = Device::factory()->create(['name' => 'OLT-ZTE-1']);
    $user = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 882001]);
    $user->devices()->attach($device->id);

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(onuUpdate($bot, $user->telegram_id, '/onustatus OLT-ZTE-1 1/1/2'))->reply();

    Queue::assertPushedOn('telnet-interactive', ExecuteBotDeviceActionJob::class, function (ExecuteBotDeviceActionJob $job) use ($device): bool {
        return $job->deviceId === $device->id
            && $job->actionKey === ActionKey::OnuList->value
            && $job->params === ['port' => '1/1/2'];
    });

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(onuUpdate($bot, $user->telegram_id, '/optic OLT-ZTE-1 1/1/2:5'))->reply();

    Queue::assertPushedOn('telnet-interactive', ExecuteBotDeviceActionJob::class, function (ExecuteBotDeviceActionJob $job) use ($device): bool {
        return $job->deviceId === $device->id
            && $job->actionKey === ActionKey::OnuOptical->value
            && ($job->params['onu'] ?? null) === '1/1/2:5'
            && ($job->params['port'] ?? null) === '1/1/2'
            && ($job->params['onu_id'] ?? null) === '1/1/2:5'
            && ($job->params['onu_index'] ?? null) === '5';
    });
});

test('/onustatus and /optic show guided inline picker when arguments are missing', function () {
    $device = Device::factory()->create(['name' => 'OLT-GUIDE']);
    $user = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 882002]);
    $user->devices()->attach($device->id);

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(onuUpdate($bot, $user->telegram_id, '/optic'))->reply();

    $bot->assertRaw(function (Request $request) use ($device): bool {
        $body = (string) $request->getBody();

        return str_contains($body, 'Select an OLT')
            && str_contains($body, "gu:optic:{$device->id}");
    });
});

test('partial optical result includes partial warning message', function () {
    $driver = new class implements OltDriver
    {
        public function supports(Device $device, ActionKey $action): bool
        {
            return true;
        }

        public function execute(Device $device, ActionKey $action, array $params = []): ActionResult
        {
            return new ActionResult(
                action: $action,
                success: true,
                data: new OpticalInfo(onu: '1/1/1:1', temperature: 40.0),
                partial: true,
                rawOutput: 'Temp: 40C',
            );
        }
    };

    app()->instance($driver::class, $driver);

    $device = Device::factory()->create(['name' => 'OLT-PARTIAL', 'driver' => $driver::class]);
    $user = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 882003]);
    $user->devices()->attach($device->id);

    $job = new ExecuteBotDeviceActionJob(
        chatId: 882003,
        messageId: 12,
        telegramUserId: $user->id,
        deviceId: $device->id,
        actionKey: ActionKey::OnuOptical->value,
        params: ['onu' => '1/1/1:1'],
    );

    $bot = Nutgram::fake();
    app()->call([$job, 'handle'], ['bot' => $bot]);

    $bot->assertRaw(fn (Request $request): bool => str_contains((string) $request->getBody(), 'Partial parse'));
});
