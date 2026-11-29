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
use OpenApi\Attributes as OA;

final class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    #[OA\Post(
        path: '/api/auth/login',
        operationId: 'login',
        description: 'Throttled to 5 attempts per minute per email and IP. Wrong password and unknown email return the same error.',
        summary: 'Log in and obtain an API token',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/LoginRequest')),
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 200, description: 'Token issued', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/IssuedToken')])),
            new OA\Response(response: 422, description: 'Invalid credentials or input', content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'The provided credentials are incorrect.', 'code' => 'invalid_credentials'])),
            new OA\Response(response: 429, description: 'Too many login attempts'),
        ],
    )]
    public function login(LoginRequest $request): IssuedTokenResource
    {
        $issuedToken = $this->authService->login(
            $request->email(),
            $request->password(),
            $request->deviceName(),
        );

        return new IssuedTokenResource($issuedToken);
    }

    #[OA\Post(
        path: '/api/auth/logout',
        operationId: 'logout',
        description: 'Other tokens of the same user (other devices) remain valid.',
        summary: 'Revoke the current token',
        security: [['bearerAuth' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 204, description: 'Token revoked'),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
        ],
    )]
    public function logout(#[CurrentUser] User $user): Response
    {
        $this->authService->logout($user);

        return response()->noContent();
    }

    #[OA\Get(
        path: '/api/auth/me',
        operationId: 'me',
        summary: 'Get the authenticated user',
        security: [['bearerAuth' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 200, description: 'Authenticated user', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/User')])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
        ],
    )]
    public function me(#[CurrentUser] User $user): UserResource
    {
        return new UserResource($user);
    }
}
