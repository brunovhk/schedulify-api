<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Provider;
use App\Models\User;

/**
 * Providers are readable by every authenticated user; only admins manage them.
 */
final class ProviderPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Provider $provider): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Provider $provider): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Provider $provider): bool
    {
        return $user->isAdmin();
    }
}
