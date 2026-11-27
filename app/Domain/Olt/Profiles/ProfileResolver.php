<?php

namespace App\Domain\Olt\Profiles;

use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\ProfileAction;

class ProfileResolver
{
    public function resolveForDevice(Device $device): ?ResolvedProfile
    {
        $profile = $device->commandProfile;

        if ($profile === null) {
            return null;
        }

        return $this->resolve($profile);
    }

    public function resolve(CommandProfile $profile): ResolvedProfile
    {
        $chain = [];
        $visited = [];
        $current = $profile;

        while ($current !== null) {
            if (isset($visited[$current->id])) {
                throw new CircularProfileInheritanceException(
                    "Circular inheritance detected for command profile '{$profile->name}' (ID {$current->id}).",
                );
            }

            $visited[$current->id] = true;
            $current->loadMissing('actions', 'parent');
            $chain[] = $current;
            $current = $current->parent;
        }

        // Reverse so root parent is applied first, child overrides last
        $chain = array_reverse($chain);

        /** @var array<string, mixed> $login */
        $login = [];
        /** @var array<string, mixed> $timeouts */
        $timeouts = [];
        /** @var array<string, ProfileAction> $actions */
        $actions = [];

        foreach ($chain as $node) {
            if (is_array($node->login)) {
                $login = array_merge($login, $node->login);
            }

            if (is_array($node->timeouts)) {
                $timeouts = array_merge($timeouts, $node->timeouts);
            }

            foreach ($node->actions as $action) {
                $actions[$action->action_key] = $action;
            }
        }

        return new ResolvedProfile(
            profile: $profile,
            login: $login,
            timeouts: $timeouts,
            actions: $actions,
        );
    }
}
