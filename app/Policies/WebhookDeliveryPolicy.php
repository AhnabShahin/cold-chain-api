<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WebhookDelivery;

class WebhookDeliveryPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, WebhookDelivery $delivery): bool
    {
        return true;
    }

    /** Only owners may manually re-send a webhook delivery. */
    public function resend(User $user, WebhookDelivery $delivery): bool
    {
        return $user->isOwner();
    }
}
