<?php

namespace Database\Factories;

use App\Models\CommandProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommandProfile>
 */
class CommandProfileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'extends_id' => null,
            'name' => fake()->unique()->words(3, true),
            'vendor' => fake()->randomElement(['ZTE', 'Huawei', 'FiberHome', 'BDCOM', 'Generic']),
            'description' => fake()->optional()->sentence(),
            'is_system' => false,
            'login' => [
                'username_prompt' => '/(Username|Login):/i',
                'password_prompt' => '/Password:/i',
                'prompt_pattern' => '/[>#]\s*$/',
            ],
            'timeouts' => [
                'connect' => 5,
                'command' => 15,
            ],
        ];
    }

    public function system(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_system' => true,
        ]);
    }

    public function extending(CommandProfile $parent): static
    {
        return $this->state(fn (array $attributes) => [
            'extends_id' => $parent->id,
        ]);
    }
}
