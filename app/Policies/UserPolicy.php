<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function create(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function update(User $user, User $employee): bool
    {
        return $user->isAdministrator() && $employee->role === 'employee';
    }

    public function delete(User $user, User $employee): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
