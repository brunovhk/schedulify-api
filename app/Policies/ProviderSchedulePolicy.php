<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Provider;
use App\Models\User;

/**
 * Working hours are visible to every authenticated user; only admins change them.
 */
final class ProviderSchedulePolicy
{
    public function viewAny(User $user, Provider $provider): bool
    {
        return true;
    }

    public function update(User $user, Provider $provider): bool
    {
        return $user->isAdmin();
    }
}
