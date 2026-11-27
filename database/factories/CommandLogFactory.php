<?php

namespace Database\Factories;

use App\Models\CommandLog;
use App\Models\Device;
use App\Models\TelegramUser;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommandLog>
 */
class CommandLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_type' => TelegramUser::class,
            'actor_id' => TelegramUser::factory(),
            'device_id' => Device::factory(),
            'action_key' => 'device.info',
            'command' => 'show version',
            'status' => 'success',
            'duration_ms' => fake()->numberBetween(50, 1200),
            'output' => 'System Version 1.0',
            'error' => null,
            'created_at' => now(),
        ];
    }

    public function failed(string $error = 'Connection timed out'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'failed',
            'output' => null,
            'error' => $error,
        ]);
    }
}
