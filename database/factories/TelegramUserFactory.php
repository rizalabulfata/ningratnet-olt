<?php

namespace Database\Factories;

use App\Enums\TelegramUserRole;
use App\Enums\TelegramUserStatus;
use App\Models\TelegramUser;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TelegramUser>
 */
class TelegramUserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'telegram_id' => fake()->unique()->numberBetween(100_000_000, 9_999_999_999),
            'username' => fake()->unique()->userName(),
            'name' => fake()->name(),
            'status' => TelegramUserStatus::Active,
            'role' => TelegramUserRole::Viewer,
            'last_seen_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TelegramUserStatus::Pending,
        ]);
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TelegramUserStatus::Active,
        ]);
    }

    public function blocked(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TelegramUserStatus::Blocked,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => TelegramUserRole::Admin,
        ]);
    }

    public function technician(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => TelegramUserRole::Technician,
        ]);
    }

    public function viewer(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => TelegramUserRole::Viewer,
        ]);
    }
}
