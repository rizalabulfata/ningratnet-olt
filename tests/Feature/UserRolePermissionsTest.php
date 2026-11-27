<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Support\Facades\Gate;

test('super admin has full access across all module gates', function () {
    $user = User::factory()->superAdmin()->create();

    $abilities = [
        'devices.viewAny',
        'devices.view',
        'devices.create',
        'devices.update',
        'devices.delete',
        'devices.testConnection',
        'profiles.viewAny',
        'profiles.view',
        'profiles.create',
        'profiles.update',
        'profiles.delete',
        'telegram-users.viewAny',
        'telegram-users.view',
        'telegram-users.update',
        'telegram-users.moderate',
        'telegram-users.delete',
        'logs.viewAny',
        'logs.view',
        'logs.export',
        'settings.viewAny',
        'settings.update',
    ];

    foreach ($abilities as $ability) {
        expect(Gate::forUser($user)->allows($ability))->toBeTrue();
    }
});

test('operator can manage devices, profiles, telegram users, and export logs, but cannot delete or manage settings', function () {
    $user = User::factory()->operator()->create();

    $allowed = [
        'devices.viewAny',
        'devices.view',
        'devices.create',
        'devices.update',
        'devices.testConnection',
        'profiles.viewAny',
        'profiles.view',
        'profiles.create',
        'profiles.update',
        'telegram-users.viewAny',
        'telegram-users.view',
        'telegram-users.update',
        'telegram-users.moderate',
        'logs.viewAny',
        'logs.view',
        'logs.export',
    ];

    $denied = [
        'devices.delete',
        'profiles.delete',
        'telegram-users.delete',
        'settings.viewAny',
        'settings.update',
    ];

    foreach ($allowed as $ability) {
        expect(Gate::forUser($user)->allows($ability))->toBeTrue();
    }

    foreach ($denied as $ability) {
        expect(Gate::forUser($user)->allows($ability))->toBeFalse();
    }
});

test('viewer has read-only access and is denied all write, delete, moderate, export, and settings gates', function () {
    $user = User::factory()->viewer()->create();

    $allowed = [
        'devices.viewAny',
        'devices.view',
        'profiles.viewAny',
        'profiles.view',
        'telegram-users.viewAny',
        'telegram-users.view',
        'logs.viewAny',
        'logs.view',
    ];

    $denied = [
        'devices.create',
        'devices.update',
        'devices.delete',
        'devices.testConnection',
        'profiles.create',
        'profiles.update',
        'profiles.delete',
        'telegram-users.update',
        'telegram-users.moderate',
        'telegram-users.delete',
        'logs.export',
        'settings.viewAny',
        'settings.update',
    ];

    foreach ($allowed as $ability) {
        expect(Gate::forUser($user)->allows($ability))->toBeTrue();
    }

    foreach ($denied as $ability) {
        expect(Gate::forUser($user)->allows($ability))->toBeFalse();
    }
});

test('super admin seeder creates super admin idempotently', function () {
    $this->seed(SuperAdminSeeder::class);
    $this->seed(SuperAdminSeeder::class);

    $admin = User::query()->where('email', 'admin@ningrat-olt.local')->first();

    expect($admin)->not->toBeNull()
        ->and($admin->role)->toBe(UserRole::SuperAdmin)
        ->and($admin->isSuperAdmin())->toBeTrue()
        ->and(User::query()->where('email', 'admin@ningrat-olt.local')->count())->toBe(1);
});
