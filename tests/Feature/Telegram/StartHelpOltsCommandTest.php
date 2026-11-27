<?php

use App\Models\Device;
use App\Models\DeviceGroup;
use App\Models\TelegramUser;
use GuzzleHttp\Psr7\Request;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;

function commandUpdate(Nutgram $bot, int $telegramId, string $text): Update
{
    $payload = json_decode(json_encode([
        'update_id' => random_int(1000, 99999),
        'message' => [
            'message_id' => 1,
            'date' => time(),
            'chat' => ['id' => $telegramId, 'type' => 'private'],
            'from' => ['id' => $telegramId, 'is_bot' => false, 'first_name' => 'Tester'],
            'text' => $text,
        ],
    ], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

    return $bot->getContainer()->get(Hydrator::class)->hydrate($payload, Update::class);
}

test('/help hides disallowed commands per role', function () {
    $viewer = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 880001]);
    $tech = TelegramUser::factory()->technician()->active()->create(['telegram_id' => 880002]);
    $admin = TelegramUser::factory()->admin()->active()->create(['telegram_id' => 880003]);

    /** @var Nutgram $bot */
    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');

    $bot->hearUpdate(commandUpdate($bot, $viewer->telegram_id, '/help'))->reply();
    $bot->assertRaw(function (Request $request): bool {
        $body = (string) $request->getBody();

        return str_contains($body, '/olts')
            && ! str_contains($body, '/reboot')
            && ! str_contains($body, '/raw');
    });

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(commandUpdate($bot, $tech->telegram_id, '/help'))->reply();
    $bot->assertRaw(function (Request $request): bool {
        $body = (string) $request->getBody();

        return str_contains($body, '/reboot')
            && ! str_contains($body, '/raw');
    });

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(commandUpdate($bot, $admin->telegram_id, '/help'))->reply();
    $bot->assertRaw(function (Request $request): bool {
        $body = (string) $request->getBody();

        return str_contains($body, '/reboot')
            && str_contains($body, '/raw');
    });
});

test('/olts lists only accessible active devices with status', function () {
    $group = DeviceGroup::factory()->create();
    $direct = Device::factory()->online()->create(['name' => 'OLT-DIRECT']);
    $grouped = Device::factory()->inGroup($group)->offline()->create(['name' => 'OLT-GROUP']);
    Device::factory()->inGroup($group)->inactive()->create(['name' => 'OLT-INACTIVE']);
    Device::factory()->online()->create(['name' => 'OLT-OTHER']);

    $user = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 880010]);
    $user->devices()->attach($direct->id);
    $user->deviceGroups()->attach($group->id);

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(commandUpdate($bot, $user->telegram_id, '/olts'))->reply();

    $bot->assertRaw(function (Request $request): bool {
        $body = (string) $request->getBody();

        return str_contains($body, 'OLT-DIRECT')
            && str_contains($body, 'OLT-GROUP')
            && ! str_contains($body, 'OLT-INACTIVE')
            && ! str_contains($body, 'OLT-OTHER');
    });
});
