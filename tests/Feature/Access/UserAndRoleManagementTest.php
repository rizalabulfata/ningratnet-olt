<?php

use App\Domain\Olt\ActionKey;
use App\Enums\UserRole;
use App\Jobs\ExecuteBotDeviceActionJob;
use App\Jobs\RunQuickCekOnuJob;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\Role;
use App\Models\TelegramUser;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;

function hydrateUpdate(Nutgram $bot, int $telegramId, ?string $text = null, ?string $callbackData = null): Update
{
    $payload = [
        'update_id' => random_int(1000, 99999),
    ];

    if ($callbackData !== null) {
        $payload['callback_query'] = [
            'id' => (string) random_int(10000, 99999),
            'from' => ['id' => $telegramId, 'is_bot' => false, 'first_name' => 'User'],
            'chat_instance' => '123',
            'data' => $callbackData,
            'message' => [
                'message_id' => 55,
                'date' => time(),
                'chat' => ['id' => $telegramId, 'type' => 'private'],
                'text' => 'Pick:',
            ],
        ];
    } else {
        $payload['message'] = [
            'message_id' => 10,
            'date' => time(),
            'chat' => ['id' => $telegramId, 'type' => 'private'],
            'from' => ['id' => $telegramId, 'is_bot' => false, 'first_name' => 'User'],
            'text' => $text ?? '/start',
        ];
    }

    $obj = json_decode(json_encode($payload, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

    return $bot->getContainer()->get(Hydrator::class)->hydrate($obj, Update::class);
}

test('RoleSeeder creates Admin and Maintenance roles with configurable panel and Telegram command permissions', function () {
    $this->seed(RoleSeeder::class);

    $admin = Role::query()->where('slug', 'admin')->firstOrFail();
    $maintenance = Role::query()->where('slug', 'maintenance')->firstOrFail();

    expect($admin->hasPermission('users.manage'))->toBeTrue()
        ->and($admin->hasPermission('roles.manage'))->toBeTrue()
        ->and($admin->hasPermission('telegram.cmd.raw'))->toBeTrue()
        ->and($maintenance->hasPermission('devices.viewAny'))->toBeTrue()
        ->and($maintenance->hasPermission('telegram.cmd.cek'))->toBeTrue()
        ->and($maintenance->hasPermission('telegram.cmd.raw'))->toBeFalse()
        ->and($maintenance->hasPermission('roles.manage'))->toBeFalse();
});

test('Admin can manage users and configure role permission policies', function () {
    $this->seed(RoleSeeder::class);
    $adminRole = Role::query()->where('slug', 'admin')->firstOrFail();
    $maintenanceRole = Role::query()->where('slug', 'maintenance')->firstOrFail();

    $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'role_id' => $adminRole->id]);
    $maintUser = User::factory()->create(['role' => UserRole::Operator, 'role_id' => $maintenanceRole->id]);

    // Maintenance user is denied roles.index & users.index initially
    $this->actingAs($maintUser)->get(route('roles.index'))->assertForbidden();
    $this->actingAs($maintUser)->get(route('users.index'))->assertForbidden();

    // Admin can view users & roles and create a new user
    $this->actingAs($admin)
        ->get(route('users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('users/Index')->has('users', 2));

    $this->actingAs($admin)
        ->post(route('users.store'), [
            'name' => 'Field Tech',
            'email' => 'tech@example.com',
            'password' => 'SecretPass123!',
            'role_id' => $maintenanceRole->id,
        ])
        ->assertRedirect();

    expect(User::query()->where('email', 'tech@example.com')->value('role_id'))->toBe($maintenanceRole->id);

    // Admin grants devices.delete to Maintenance role
    $this->actingAs($admin)
        ->put(route('roles.update', $maintenanceRole), [
            'name' => $maintenanceRole->name,
            'description' => $maintenanceRole->description,
            'permissions' => [...$maintenanceRole->permissions, 'devices.delete'],
        ])
        ->assertRedirect();

    $maintUser->refresh();
    expect($maintUser->hasPermission('devices.delete'))->toBeTrue();
});

test('AuthorizeTelegramCommand blocks /raw for Maintenance role without telegram.cmd.raw', function () {
    $this->seed(RoleSeeder::class);
    $maintenanceRole = Role::query()->where('slug', 'maintenance')->firstOrFail();

    $device = Device::factory()->create(['name' => 'OLT-AUTH']);
    $tgUser = TelegramUser::factory()->admin()->active()->create([
        'telegram_id' => 665544,
        'role_id' => $maintenanceRole->id,
    ]);
    $tgUser->devices()->attach($device->id);

    Queue::fake();

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(hydrateUpdate($bot, $tgUser->telegram_id, '/raw OLT-AUTH show version'))
        ->reply()
        ->assertReplyText('⛔ Anda tidak memiliki izin untuk perintah /raw.');
    Queue::assertNothingPushed();
});

test('AuthorizeTelegramCommand allows /raw once telegram.cmd.raw is granted on role', function () {
    $this->seed(RoleSeeder::class);
    $maintenanceRole = Role::query()->where('slug', 'maintenance')->firstOrFail();
    $maintenanceRole->update([
        'permissions' => [...$maintenanceRole->permissions, 'telegram.cmd.raw'],
    ]);

    $device = Device::factory()->create(['name' => 'OLT-AUTH-2']);
    $tgUser = TelegramUser::factory()->admin()->active()->create([
        'telegram_id' => 665545,
        'role_id' => $maintenanceRole->id,
    ]);
    $tgUser->devices()->attach($device->id);

    Queue::fake();

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(hydrateUpdate($bot, $tgUser->telegram_id, '/raw OLT-AUTH-2 show version'))
        ->reply();

    Queue::assertPushedOn('telnet-interactive', ExecuteBotDeviceActionJob::class);
});

test('/cek works without onu prefix (/cek mila_tonggel)', function () {
    Queue::fake();

    $device = Device::factory()->create(['name' => 'OLT-KANTOR']);
    $inv = OnuInventory::query()->create([
        'device_id' => $device->id,
        'onu_id' => '0/2/4:20',
        'pon_port' => '0/2/4',
        'name' => 'mila_tonggel',
        'status' => 'Normal',
    ]);

    $tgUser = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 522042837]);
    $tgUser->devices()->attach($device->id);

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(hydrateUpdate($bot, $tgUser->telegram_id, '/cek mila_tonggel'))->reply();

    Queue::assertPushedOn('telnet-interactive', RunQuickCekOnuJob::class, fn (RunQuickCekOnuJob $job): bool => $job->inventoryId === $inv->id);
});

test('/onustatus shows PON port picker after OLT selection and dispatches OnuList on port selection', function () {
    Queue::fake();

    $device = Device::factory()->create(['name' => 'OLT-KANTOR-2']);
    OnuInventory::query()->create([
        'device_id' => $device->id,
        'onu_id' => '0/2/4:20',
        'pon_port' => '0/2/4',
        'name' => 'mila_tonggel',
        'status' => 'Normal',
    ]);

    $tgUser = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 522042838]);
    $tgUser->devices()->attach($device->id);

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');
    $bot->hearUpdate(hydrateUpdate($bot, $tgUser->telegram_id, callbackData: "gu:onustatus:{$device->id}"))
        ->reply()
        ->assertCalled('editMessageText')
        ->assertRaw(fn ($req): bool => str_contains((string) $req->getBody(), '0/2/4') || str_contains((string) $req->getBody(), '0\\/2\\/4'), 1);

    $bot->hearUpdate(hydrateUpdate($bot, $tgUser->telegram_id, callbackData: "gup:{$device->id}:0/2/4"))->reply();

    Queue::assertPushedOn('telnet-interactive', ExecuteBotDeviceActionJob::class, fn (ExecuteBotDeviceActionJob $job): bool => $job->deviceId === $device->id
        && $job->actionKey === ActionKey::OnuList->value
        && $job->params === ['port' => '0/2/4']);
});
