<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class CommandLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::Operator, UserRole::Viewer);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function export(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::Operator);
    }
}
