<?php

namespace App\Policies;

use App\Models\Concerns\OwnedByMembership;
use App\Models\Membership;
use App\Models\User;

/**
 * In-app notifications belong to exactly one membership in the active tenant.
 * Notifications are informational only; the subject page rechecks its own
 * policy before any action.
 */
class NotificationPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'notification.view');
    }

    public function view(User $user, OwnedByMembership $notification): bool
    {
        return $this->isOwner($user, $notification);
    }

    public function read(User $user, OwnedByMembership $notification): bool
    {
        return $this->isOwner($user, $notification);
    }

    public function open(User $user, OwnedByMembership $notification): bool
    {
        return $this->isOwner($user, $notification);
    }

    public function readAll(User $user): bool
    {
        return $this->allows($user, 'notification.view');
    }

    private function isOwner(User $user, OwnedByMembership $notification): bool
    {
        if (! $this->sameTenant($notification) || ! $this->allows($user, 'notification.view')) {
            return false;
        }

        $membership = $this->actorMembership($user);

        return $membership instanceof Membership
            && $notification->ownerMembershipId() === $membership->id;
    }
}
