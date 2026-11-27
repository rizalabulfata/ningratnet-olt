<?php

use App\Models\CommandProfile;
use App\Models\ProfileAction;
use App\Models\User;

test('invalid regex is rejected with field error when saving profile', function () {
    $operator = User::factory()->operator()->create();

    $this->actingAs($operator)
        ->post(route('command-profiles.store'), [
            'name' => 'Bad Regex Profile',
            'login' => [
                'prompt_pattern' => '/[unclosed/',
            ],
        ])
        ->assertSessionHasErrors('login.prompt_pattern');
});

test('cloning a profile creates an independent copy with its actions', function () {
    $operator = User::factory()->operator()->create();
    $source = CommandProfile::factory()->system()->create(['name' => 'Generic Telnet']);
    ProfileAction::factory()->create([
        'command_profile_id' => $source->id,
        'action_key' => 'device.info',
        'commands' => ['show version'],
    ]);

    $this->actingAs($operator)
        ->post(route('command-profiles.clone', $source))
        ->assertRedirect();

    $copy = CommandProfile::query()->where('name', 'Generic Telnet (Copy)')->firstOrFail();

    expect($copy->is_system)->toBeFalse()
        ->and($copy->actions)->toHaveCount(1)
        ->and($copy->actions->first()->commands)->toBe(['show version']);
});

test('circular profile inheritance is prevented', function () {
    $operator = User::factory()->operator()->create();
    $a = CommandProfile::factory()->create(['name' => 'Profile A']);
    $b = CommandProfile::factory()->extending($a)->create(['name' => 'Profile B']);

    $this->actingAs($operator)
        ->put(route('command-profiles.update', $a), [
            'name' => 'Profile A',
            'extends_id' => $b->id,
        ])
        ->assertSessionHasErrors('extends_id');
});
