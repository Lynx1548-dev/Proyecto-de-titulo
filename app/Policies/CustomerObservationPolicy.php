<?php

namespace App\Policies;

use App\Models\CustomerObservation;
use App\Models\User;

class CustomerObservationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && in_array($user->role, ['admin', 'employee'], true);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, CustomerObservation $observation): bool
    {
        return $this->viewAny($user) && ! $observation->customer->trashed();
    }

    public function update(User $user, CustomerObservation $observation): bool
    {
        return false;
    }

    public function delete(User $user, CustomerObservation $observation): bool
    {
        return false;
    }
}
