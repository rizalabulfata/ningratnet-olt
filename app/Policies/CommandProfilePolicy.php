<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\CommandProfile;
use App\Models\User;

class CommandProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::Operator, UserRole::Viewer);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::Operator);
    }

    public function update(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::Operator);
    }

    public function delete(User $user, ?CommandProfile $profile = null): bool
    {
        if ($profile !== null && $profile->is_system) {
            return false;
        }

        return $user->isSuperAdmin();
    }
}
