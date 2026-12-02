<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner();
    }

    public function view(User $user, User $target): bool
    {
        return $user->isOwner();
    }

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    public function update(User $user, User $target): bool
    {
        return $user->isOwner();
    }

    public function delete(User $user, User $target): bool
    {
        // Owners manage users, but cannot delete themselves.
        return $user->isOwner() && $user->id !== $target->id;
    }
}
