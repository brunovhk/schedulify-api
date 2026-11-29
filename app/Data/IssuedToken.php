<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\User;

/**
 * Result of a successful login: the authenticated user and their new API token.
 */
final readonly class IssuedToken
{
    public function __construct(
        public User $user,
        public string $plainTextToken,
    ) {}
}
