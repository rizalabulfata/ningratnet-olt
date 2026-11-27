<?php

use App\Models\CommandProfile;
use App\Models\ProfileAction;
use App\Models\ProfileVersion;
use Illuminate\Support\Facades\Schema;

test('command profile tables exist with expected columns', function () {
    expect(Schema::hasTable('command_profiles'))->toBeTrue()
        ->and(Schema::hasTable('profile_actions'))->toBeTrue()
        ->and(Schema::hasTable('profile_versions'))->toBeTrue()
        ->and(Schema::hasColumns('command_profiles', ['id', 'extends_id', 'name', 'vendor', 'is_system', 'login', 'timeouts']))->toBeTrue()
        ->and(Schema::hasColumns('profile_actions', ['id', 'command_profile_id', 'action_key', 'commands', 'parser', 'is_write', 'cache_ttl']))->toBeTrue()
        ->and(Schema::hasColumns('profile_versions', ['id', 'command_profile_id', 'version', 'snapshot', 'created_by', 'created_at']))->toBeTrue();
});

test('command profile casts json fields and resolves parent, actions, and versions relations', function () {
    $parent = CommandProfile::factory()->system()->create(['name' => 'Generic Telnet']);
    $child = CommandProfile::factory()->extending($parent)->create(['name' => 'ZTE C320']);

    $action = ProfileAction::factory()->create([
        'command_profile_id' => $child->id,
        'action_key' => 'onu.optical',
        'commands' => ['show pon power attenuation gpon-onu_{onu}'],
        'parser' => ['type' => 'regex', 'pattern' => '/Rx:(?<rx>-?\d+\.\d+)/'],
    ]);

    $version = ProfileVersion::factory()->create([
        'command_profile_id' => $child->id,
        'version' => 1,
    ]);

    $child->refresh();

    expect($child->parent)->not->toBeNull()
        ->and($child->parent->is($parent))->toBeTrue()
        ->and($parent->children->contains($child))->toBeTrue()
        ->and($child->actions)->toHaveCount(1)
        ->and($child->actions->first()->is($action))->toBeTrue()
        ->and($child->actions->first()->commands)->toBe(['show pon power attenuation gpon-onu_{onu}'])
        ->and($child->actions->first()->parser)->toBe(['type' => 'regex', 'pattern' => '/Rx:(?<rx>-?\d+\.\d+)/'])
        ->and($child->login)->toBeArray()
        ->and($child->timeouts)->toBeArray()
        ->and($child->versions)->toHaveCount(1)
        ->and($child->versions->first()->is($version))->toBeTrue();
});
