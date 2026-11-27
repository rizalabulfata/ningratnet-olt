<?php

use App\Enums\TelegramUserRole;
use App\Models\Device;
use App\Models\DeviceGroup;
use App\Models\TelegramUser;
use App\Models\User;
use App\Services\Telegram\TelegramAccessGuard;

test('updating telegram user role and scopes immediately invalidates bot access cache', function () {
    $operator = User::factory()->operator()->create();
    $group = DeviceGroup::factory()->create();
    $d1 = Device::factory()->create(['is_active' => true]);
    $d2 = Device::factory()->inGroup($group)->create(['is_active' => true]);

    $tgUser = TelegramUser::factory()->viewer()->active()->create();
    $tgUser->devices()->attach($d1->id);

    $guard = app(TelegramAccessGuard::class);

    // Warm the cache
    expect($guard->canAccessDevice($tgUser, $d1))->toBeTrue()
        ->and($guard->canAccessDevice($tgUser, $d2))->toBeFalse();

    // Update role to technician and switch scope from d1 to group (which contains d2)
    $this->actingAs($operator)
        ->put(route('telegram-users.update', $tgUser), [
            'role' => TelegramUserRole::Technician->value,
            'device_ids' => [],
            'device_group_ids' => [$group->id],
        ])
        ->assertRedirect();

    $freshUser = $tgUser->fresh();
    expect($freshUser->role)->toBe(TelegramUserRole::Technician)
        ->and($guard->canAccessDevice($freshUser, $d1))->toBeFalse()
        ->and($guard->canAccessDevice($freshUser, $d2))->toBeTrue();
});
