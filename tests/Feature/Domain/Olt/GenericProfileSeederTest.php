<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Models\CommandProfile;
use App\Models\User;
use Database\Seeders\GenericCommandProfileSeeder;
use Illuminate\Support\Facades\Gate;

test('GenericCommandProfileSeeder is idempotent and resolves all normalized actions', function () {
    $this->seed(GenericCommandProfileSeeder::class);
    $this->seed(GenericCommandProfileSeeder::class);

    expect(CommandProfile::query()->where('name', 'Generic Telnet')->count())->toBe(1);

    $profile = CommandProfile::query()->where('name', 'Generic Telnet')->firstOrFail();
    expect($profile->is_system)->toBeTrue();

    $resolved = (new ProfileResolver)->resolve($profile);

    foreach (ActionKey::cases() as $action) {
        if ($action === ActionKey::Raw) {
            continue;
        }

        expect($resolved->action($action))->not->toBeNull();
    }
});

test('system command profile cannot be deleted even by super admin', function () {
    $this->seed(GenericCommandProfileSeeder::class);

    $systemProfile = CommandProfile::query()->where('name', 'Generic Telnet')->firstOrFail();
    $customProfile = CommandProfile::factory()->create(['is_system' => false]);
    $superAdmin = User::factory()->superAdmin()->create();

    expect(Gate::forUser($superAdmin)->allows('delete', $systemProfile))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('delete', $customProfile))->toBeTrue();
});
