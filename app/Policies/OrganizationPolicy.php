<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

final class OrganizationPolicy
{
    public function managePaystack(User $user, Organization $organization): bool
    {
        return $organization->canManagePaystackConfig($user);
    }

    public function lockPaystack(User $user, Organization $organization): bool
    {
        return $user->isSuperAdmin();
    }

    public function manageSms(User $user, Organization $organization): bool
    {
        return $organization->canManageSmsConfig($user);
    }

    public function lockSms(User $user, Organization $organization): bool
    {
        return $user->isSuperAdmin();
    }
}
