<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Models\CommandProfile;
use App\Models\ProfileAction;
use App\Models\User;

test('profile action can be overridden and reverted to inherited', function () {
    $operator = User::factory()->operator()->create();
    $parent = CommandProfile::factory()->system()->create();
    ProfileAction::factory()->create([
        'command_profile_id' => $parent->id,
        'action_key' => ActionKey::OnuOptical->value,
        'commands' => ['parent cmd {onu}'],
        'cache_ttl' => 60,
    ]);

    $child = CommandProfile::factory()->extending($parent)->create();

    $this->actingAs($operator)
        ->put(route('command-profiles.actions.upsert', $child), [
            'action_key' => ActionKey::OnuOptical->value,
            'commands' => ['child cmd {onu}'],
            'parser' => [
                'type' => 'regex',
                'pattern' => '/Rx:(?<rx_power>-?\d+\.\d+)/',
            ],
            'is_write' => false,
            'cache_ttl' => 30,
        ])
        ->assertRedirect();

    $resolver = new ProfileResolver;
    expect($resolver->resolve($child)->action(ActionKey::OnuOptical)?->commands)
        ->toBe(['child cmd {onu}']);

    $this->actingAs($operator)
        ->delete(route('command-profiles.actions.revert', [
            'commandProfile' => $child,
            'actionKey' => ActionKey::OnuOptical->value,
        ]))
        ->assertRedirect();

    expect($resolver->resolve($child->fresh())->action(ActionKey::OnuOptical)?->commands)
        ->toBe(['parent cmd {onu}']);
});

test('profile action rejects invalid parser type or invalid regex', function () {
    $operator = User::factory()->operator()->create();
    $profile = CommandProfile::factory()->create();

    $this->actingAs($operator)
        ->put(route('command-profiles.actions.upsert', $profile), [
            'action_key' => ActionKey::OnuOptical->value,
            'commands' => ['show optical'],
            'parser' => [
                'type' => 'regex',
                'pattern' => '/[bad-regex/',
            ],
            'cache_ttl' => 30,
        ])
        ->assertSessionHasErrors('parser.pattern');
});
