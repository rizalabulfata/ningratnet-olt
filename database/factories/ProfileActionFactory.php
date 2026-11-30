<?php

namespace Database\Factories;

use App\Enums\ProfileActionStatus;
use App\Models\CommandProfile;
use App\Models\ProfileAction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProfileAction>
 */
class ProfileActionFactory extends Factory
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
            'action_key' => 'device.info',
            'commands' => ['show version'],
            'parser' => [
                'type' => 'regex',
                'pattern' => '/Version\s+(?<version>\S+)/',
            ],
            'is_write' => false,
            'cache_ttl' => 60,
            'status' => ProfileActionStatus::Verified->value,
        ];
    }
}
