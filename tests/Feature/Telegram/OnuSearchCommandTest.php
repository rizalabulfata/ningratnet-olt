<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Drivers\OltDriver;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Jobs\SearchOnuOnDeviceJob;
use App\Models\Device;
use App\Models\TelegramUser;
use GuzzleHttp\Psr7\Request;
use Illuminate\Support\Facades\Queue;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;

function searchUpdate(Nutgram $bot, int $telegramId, string $text): Update
{
    $payload = json_decode(json_encode([
        'update_id' => random_int(1000, 99999),
        'message' => [
            'message_id' => 40,
            'date' => time(),
            'chat' => ['id' => $telegramId, 'type' => 'private'],
            'from' => ['id' => $telegramId, 'is_bot' => false, 'first_name' => 'Tech'],
            'text' => $text,
        ],
    ], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

    return $bot->getContainer()->get(Hydrator::class)->hydrate($payload, Update::class);
}

test('/onu fans out parallel jobs only for accessible OLTs', function () {
    Queue::fake();

    $olt1 = Device::factory()->create(['name' => 'OLT-1']);
    $olt2 = Device::factory()->create(['name' => 'OLT-2']);
    $unscoped = Device::factory()->create(['name' => 'OLT-UNSCOPED']);

    $user = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 884001]);
    $user->devices()->attach([$olt1->id, $olt2->id]);

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(searchUpdate($bot, $user->telegram_id, '/onu ZTEGC1234'))->reply();

    Queue::assertCount(2);
    Queue::assertPushedOn('telnet-bulk', SearchOnuOnDeviceJob::class);
    Queue::assertNotPushed(SearchOnuOnDeviceJob::class, fn (SearchOnuOnDeviceJob $job): bool => $job->deviceId === $unscoped->id);
});

test('SearchOnuOnDeviceJob aggregates results and a failing/slow device does not block others', function () {
    $mixedDriver = new class implements OltDriver
    {
        public function supports(Device $device, ActionKey $action): bool
        {
            return true;
        }

        public function execute(Device $device, ActionKey $action, array $params = []): ActionResult
        {
            if ($device->name === 'OLT-SLOW') {
                throw new TelnetTimeoutException('Timed out');
            }

            return new ActionResult(
                action: $action,
                success: true,
                data: [new Onu(id: '1/1/1:7', sn: 'ZTEGC1234', status: 'working', name: 'Customer-7')],
            );
        }
    };

    app()->instance($mixedDriver::class, $mixedDriver);

    $slowOlt = Device::factory()->create(['name' => 'OLT-SLOW', 'driver' => $mixedDriver::class]);
    $fastOlt = Device::factory()->create(['name' => 'OLT-FAST', 'driver' => $mixedDriver::class]);
    $user = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 884002]);
    $user->devices()->attach([$slowOlt->id, $fastOlt->id]);

    $bot = Nutgram::fake();

    $slowJob = new SearchOnuOnDeviceJob('search-1', 884002, 50, $user->id, $slowOlt->id, 'ZTEGC1234', 2);
    $fastJob = new SearchOnuOnDeviceJob('search-1', 884002, 50, $user->id, $fastOlt->id, 'ZTEGC1234', 2);

    app()->call([$slowJob, 'handle'], ['bot' => $bot]);
    app()->call([$fastJob, 'handle'], ['bot' => $bot]);

    $bot->assertRaw(function (Request $request): bool {
        $body = (string) $request->getBody();

        return str_contains($body, 'OLT-FAST')
            && str_contains($body, 'ZTEGC1234')
            && str_contains($body, 'Checked 2/2');
    }, index: 1);
});
