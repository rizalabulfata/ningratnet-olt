<?php

use App\Domain\Olt\ActionKey;
use App\Models\Device;
use App\Models\DeviceGroup;
use App\Models\TelegramUser;
use App\Services\Telegram\TelegramAccessDeniedException;
use App\Services\Telegram\TelegramAccessGuard;

test('TelegramAccessGuard enforces role x action matrix', function (string $roleMethod, ActionKey $action, bool $expected) {
    $user = TelegramUser::factory()->{$roleMethod}()->active()->create();
    $guard = new TelegramAccessGuard;

    expect($guard->canPerformAction($user, $action))->toBe($expected);
})->with([
    'admin read' => ['admin', ActionKey::OnuOptical, true],
    'admin write' => ['admin', ActionKey::OnuReboot, true],
    'admin raw' => ['admin', ActionKey::Raw, true],
    'technician read' => ['technician', ActionKey::OnuOptical, true],
    'technician write' => ['technician', ActionKey::OnuReboot, true],
    'technician raw' => ['technician', ActionKey::Raw, false],
    'viewer read' => ['viewer', ActionKey::OnuOptical, true],
    'viewer write' => ['viewer', ActionKey::OnuReboot, false],
    'viewer raw' => ['viewer', ActionKey::Raw, false],
]);

test('TelegramAccessGuard enforces direct and group device scopes and active status', function () {
    $group = DeviceGroup::factory()->create();
    $directDevice = Device::factory()->create(['is_active' => true]);
    $groupDevice = Device::factory()->inGroup($group)->create(['is_active' => true]);
    $inactiveDevice = Device::factory()->inGroup($group)->create(['is_active' => false]);
    $unscopedDevice = Device::factory()->create(['is_active' => true]);

    $user = TelegramUser::factory()->technician()->active()->create();
    $user->devices()->attach($directDevice->id);
    $user->deviceGroups()->attach($group->id);

    $guard = new TelegramAccessGuard;

    $accessibleIds = $guard->accessibleDevices($user)->pluck('id')->all();

    expect($accessibleIds)->toContain($directDevice->id, $groupDevice->id)
        ->not->toContain($inactiveDevice->id, $unscopedDevice->id)
        ->and($guard->canAccessDevice($user, $directDevice))->toBeTrue()
        ->and($guard->canAccessDevice($user, $groupDevice))->toBeTrue()
        ->and($guard->canAccessDevice($user, $inactiveDevice))->toBeFalse()
        ->and($guard->canAccessDevice($user, $unscopedDevice))->toBeFalse();

    $guard->authorize($user, $directDevice, ActionKey::OnuReboot);

    expect(fn () => $guard->authorize($user, $unscopedDevice, ActionKey::OnuOptical))
        ->toThrow(TelegramAccessDeniedException::class);

    expect(fn () => $guard->authorize($user, $directDevice, ActionKey::Raw))
        ->toThrow(TelegramAccessDeniedException::class);
});
