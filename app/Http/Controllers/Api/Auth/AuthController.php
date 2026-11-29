<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\IssuedTokenResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;

final class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function login(LoginRequest $request): IssuedTokenResource
    {
        $issuedToken = $this->authService->login(
            $request->email(),
            $request->password(),
            $request->deviceName(),
        );

        return new IssuedTokenResource($issuedToken);
    }

    public function logout(#[CurrentUser] User $user): Response
    {
        $this->authService->logout($user);

        return response()->noContent();
    }

    public function me(#[CurrentUser] User $user): UserResource
    {
        return new UserResource($user);
    }
}
