<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class DevicePolicy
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

    public function delete(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function testConnection(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::Operator);
    }
}
