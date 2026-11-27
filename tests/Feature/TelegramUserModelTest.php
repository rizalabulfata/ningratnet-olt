<?php

use App\Enums\TelegramUserRole;
use App\Enums\TelegramUserStatus;
use App\Models\Device;
use App\Models\DeviceGroup;
use App\Models\TelegramUser;
use Illuminate\Support\Facades\Schema;

test('telegram_users and scope pivot tables exist with expected columns', function () {
    expect(Schema::hasTable('telegram_users'))->toBeTrue()
        ->and(Schema::hasTable('telegram_user_device'))->toBeTrue()
        ->and(Schema::hasTable('telegram_user_device_group'))->toBeTrue()
        ->and(Schema::hasColumns('telegram_users', ['id', 'telegram_id', 'username', 'name', 'status', 'role', 'last_seen_at']))->toBeTrue();
});

test('telegram user can be scoped to individual devices and device groups', function () {
    $telegramUser = TelegramUser::factory()->technician()->active()->create();
    $directDevice = Device::factory()->create();
    $group = DeviceGroup::factory()->create();
    $groupDevice = Device::factory()->inGroup($group)->create();

    $telegramUser->devices()->attach($directDevice->id);
    $telegramUser->deviceGroups()->attach($group->id);

    $telegramUser->refresh();

    expect($telegramUser->status)->toBe(TelegramUserStatus::Active)
        ->and($telegramUser->role)->toBe(TelegramUserRole::Technician)
        ->and($telegramUser->devices)->toHaveCount(1)
        ->and($telegramUser->devices->first()->is($directDevice))->toBeTrue()
        ->and($telegramUser->deviceGroups)->toHaveCount(1)
        ->and($telegramUser->deviceGroups->first()->is($group))->toBeTrue()
        ->and($directDevice->telegramUsers->contains($telegramUser))->toBeTrue()
        ->and($group->telegramUsers->contains($telegramUser))->toBeTrue()
        ->and($groupDevice->group->is($group))->toBeTrue();
});
