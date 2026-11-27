<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Profiles\CircularProfileInheritanceException;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Models\CommandProfile;
use App\Models\ProfileAction;

test('ProfileResolver merges login, timeouts, and overrides actions from parent', function () {
    $parent = CommandProfile::factory()->system()->create([
        'name' => 'Generic',
        'login' => ['username_prompt' => '/Login:/', 'password_prompt' => '/Password:/', 'prompt_pattern' => '/#$/'],
        'timeouts' => ['connect' => 5, 'command' => 15],
    ]);

    ProfileAction::factory()->create([
        'command_profile_id' => $parent->id,
        'action_key' => ActionKey::DeviceInfo->value,
        'commands' => ['show version'],
    ]);

    ProfileAction::factory()->create([
        'command_profile_id' => $parent->id,
        'action_key' => ActionKey::PonList->value,
        'commands' => ['show pon generic'],
    ]);

    $child = CommandProfile::factory()->extending($parent)->create([
        'name' => 'ZTE C320',
        'login' => ['username_prompt' => '/Username:/'],
        'timeouts' => ['command' => 25],
    ]);

    ProfileAction::factory()->create([
        'command_profile_id' => $child->id,
        'action_key' => ActionKey::PonList->value,
        'commands' => ['show gpon onu state gpon-olt_1/1/1'],
    ]);

    $resolved = (new ProfileResolver)->resolve($child);

    expect($resolved->login)->toBe([
        'username_prompt' => '/Username:/',
        'password_prompt' => '/Password:/',
        'prompt_pattern' => '/#$/',
    ])
        ->and($resolved->timeouts)->toBe([
            'connect' => 5,
            'command' => 25,
        ])
        ->and($resolved->action(ActionKey::DeviceInfo)?->commands)->toBe(['show version'])
        ->and($resolved->action(ActionKey::PonList)?->commands)->toBe(['show gpon onu state gpon-olt_1/1/1']);
});

test('ProfileResolver detects circular inheritance', function () {
    $a = CommandProfile::factory()->create(['name' => 'Profile A']);
    $b = CommandProfile::factory()->extending($a)->create(['name' => 'Profile B']);

    $a->update(['extends_id' => $b->id]);

    expect(fn () => (new ProfileResolver)->resolve($b->fresh()))
        ->toThrow(CircularProfileInheritanceException::class);
});
