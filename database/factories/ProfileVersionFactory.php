<?php

namespace Database\Factories;

use App\Models\CommandProfile;
use App\Models\ProfileVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProfileVersion>
 */
class ProfileVersionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'command_profile_id' => CommandProfile::factory(),
            'version' => 1,
            'snapshot' => [
                'login' => ['prompt_pattern' => '/[>#]\s*$/'],
                'actions' => [],
            ],
            'created_by' => User::factory(),
            'created_at' => now(),
        ];
    }
}
