<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\IssuedToken;
use App\Exceptions\Auth\InvalidCredentialsException;
use App\Models\User;
use Illuminate\Contracts\Hashing\Hasher;
use Laravel\Sanctum\PersonalAccessToken;

final class AuthService
{
    public function __construct(
        private readonly Hasher $hasher,
    ) {}

    /**
     * Verifies credentials and issues a new Sanctum token for the given device.
     * Any previous token for the same device is revoked, so re-logging in from
     * one device never accumulates stale tokens.
     *
     * @throws InvalidCredentialsException
     */
    public function login(string $email, string $password, string $deviceName): IssuedToken
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! $this->hasher->check($password, $user->password)) {
            throw new InvalidCredentialsException;
        }

        $user->tokens()->where('name', $deviceName)->delete();

        return new IssuedToken(
            user: $user,
            plainTextToken: $user->createToken($deviceName)->plainTextToken,
        );
    }

    /**
     * Revokes the token used to authenticate the current request.
     */
    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }
}
