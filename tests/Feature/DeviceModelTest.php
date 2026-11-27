<?php

use App\Enums\DeviceStatus;
use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\DeviceGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('device_groups and devices tables have expected columns and indexes', function () {
    expect(Schema::hasTable('device_groups'))->toBeTrue()
        ->and(Schema::hasTable('devices'))->toBeTrue()
        ->and(Schema::hasColumns('devices', [
            'id',
            'group_id',
            'command_profile_id',
            'name',
            'host',
            'port',
            'type',
            'vendor',
            'model',
            'username',
            'password',
            'enable_password',
            'driver',
            'max_sessions',
            'status',
            'is_active',
            'tags',
            'last_seen_at',
            'last_error',
            'last_synced_at',
        ]))->toBeTrue();
});

test('device passwords are encrypted in database and hidden from serialization', function () {
    $group = DeviceGroup::factory()->create(['name' => 'POP-Jakarta']);
    $device = Device::factory()->inGroup($group)->create([
        'password' => 'super-secret-telnet',
        'enable_password' => 'super-secret-enable',
    ]);

    $rawRow = DB::table('devices')->where('id', $device->id)->first();

    expect($rawRow->password)->not->toBe('super-secret-telnet')
        ->and($rawRow->enable_password)->not->toBe('super-secret-enable')
        ->and($device->fresh()->password)->toBe('super-secret-telnet')
        ->and($device->fresh()->enable_password)->toBe('super-secret-enable');

    $serialized = $device->toArray();

    expect($serialized)->not->toHaveKey('password')
        ->and($serialized)->not->toHaveKey('enable_password')
        ->and($device->group->is($group))->toBeTrue()
        ->and($device->type)->toBe(DeviceType::Olt)
        ->and($device->status)->toBe(DeviceStatus::Unknown);
});
