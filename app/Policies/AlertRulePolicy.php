<?php

namespace App\Policies;

use App\Models\AlertRule;
use App\Models\User;

class AlertRulePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, AlertRule $rule): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    public function update(User $user, AlertRule $rule): bool
    {
        return $user->isOwner();
    }

    public function delete(User $user, AlertRule $rule): bool
    {
        return $user->isOwner();
    }
}
