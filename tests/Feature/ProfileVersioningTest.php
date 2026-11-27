<?php

use App\Domain\Olt\ActionKey;
use App\Models\CommandProfile;
use App\Models\User;

test('saving profile and actions creates snapshots and rollback restores exact state with a new version', function () {
    $operator = User::factory()->operator()->create();

    $this->actingAs($operator)
        ->post(route('command-profiles.store'), [
            'name' => 'Versioned Profile',
            'vendor' => 'ZTE',
            'timeouts' => ['connect' => 5, 'login' => 10, 'command' => 15],
        ])
        ->assertRedirect();

    $profile = CommandProfile::query()->where('name', 'Versioned Profile')->firstOrFail();
    expect($profile->versions()->count())->toBe(1);

    // Version 2: add an action
    $this->actingAs($operator)
        ->put(route('command-profiles.actions.upsert', $profile), [
            'action_key' => ActionKey::DeviceInfo->value,
            'commands' => ['show version v1'],
            'parser' => ['type' => 'regex', 'pattern' => '/v1/'],
            'cache_ttl' => 60,
        ])
        ->assertRedirect();

    expect($profile->versions()->count())->toBe(2);
    $v2 = $profile->versions()->where('version', 2)->firstOrFail();

    // Version 3: modify action and timeouts
    $this->actingAs($operator)
        ->put(route('command-profiles.actions.upsert', $profile), [
            'action_key' => ActionKey::DeviceInfo->value,
            'commands' => ['show version v2'],
            'parser' => ['type' => 'regex', 'pattern' => '/v2/'],
            'cache_ttl' => 120,
        ])
        ->assertRedirect();

    expect($profile->versions()->count())->toBe(3)
        ->and($profile->actions()->first()->commands)->toBe(['show version v2']);

    // Rollback to v2 -> restores v1 commands and creates version 4
    $this->actingAs($operator)
        ->post(route('command-profiles.versions.rollback', [
            'commandProfile' => $profile,
            'version' => $v2,
        ]))
        ->assertRedirect();

    $fresh = $profile->fresh();
    expect($fresh->versions()->count())->toBe(4)
        ->and($fresh->actions()->first()->commands)->toBe(['show version v1'])
        ->and($fresh->actions()->first()->cache_ttl)->toBe(60);
});
