<?php

namespace App\Policies;

use App\Models\Sensor;
use App\Models\User;

/**
 * Owners manage; everyone in the tenant can view. Tenant ownership itself is
 * already guaranteed by the global tenant scope (a foreign sensor is a 404
 * before any policy runs), so these checks are purely about role.
 */
class SensorPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Sensor $sensor): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    public function update(User $user, Sensor $sensor): bool
    {
        return $user->isOwner();
    }

    public function delete(User $user, Sensor $sensor): bool
    {
        return $user->isOwner();
    }
}
