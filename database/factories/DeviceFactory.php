<?php

namespace Database\Factories;

use App\Enums\DeviceStatus;
use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\DeviceGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'group_id' => null,
            'command_profile_id' => null,
            'name' => fake()->unique()->bothify('OLT-##??'),
            'host' => fake()->localIpv4(),
            'port' => 23,
            'type' => DeviceType::Olt,
            'vendor' => fake()->randomElement(['ZTE', 'Huawei', 'FiberHome', 'BDCOM']),
            'model' => fake()->bothify('C3##'),
            'username' => 'admin',
            'password' => 'secret-password',
            'enable_password' => 'enable-secret',
            'driver' => null,
            'max_sessions' => 1,
            'status' => DeviceStatus::Unknown,
            'is_active' => true,
            'tags' => ['core'],
        ];
    }

    public function inGroup(?DeviceGroup $group = null): static
    {
        return $this->state(fn (array $attributes) => [
            'group_id' => $group !== null ? $group->id : DeviceGroup::factory(),
        ]);
    }

    public function online(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DeviceStatus::Online,
            'last_seen_at' => now(),
        ]);
    }

    public function offline(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DeviceStatus::Offline,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
