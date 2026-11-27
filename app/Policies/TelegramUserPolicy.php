<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class TelegramUserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::Operator, UserRole::Viewer);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::Operator);
    }

    public function moderate(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::Operator);
    }

    public function delete(User $user): bool
    {
        return $user->isSuperAdmin();
    }
}
