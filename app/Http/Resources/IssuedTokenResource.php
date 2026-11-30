<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Data\IssuedToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @property IssuedToken $resource
 */
#[OA\Schema(
    schema: 'IssuedToken',
    required: ['token_type', 'access_token', 'expires_at', 'user'],
    properties: [
        new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
        new OA\Property(property: 'access_token', type: 'string', example: '1|Xk3n9vQ2mB7pL4sR8tY1uW6zA0cD5eF2gH3jK9lN'),
        new OA\Property(property: 'expires_at', description: 'When the token stops working; null if tokens never expire', type: 'string', format: 'date-time', nullable: true, example: '2030-01-14T09:00:00+00:00'),
        new OA\Property(property: 'user', ref: '#/components/schemas/User'),
    ],
    type: 'object',
)]
final class IssuedTokenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'token_type' => 'Bearer',
            'access_token' => $this->resource->plainTextToken,
            'expires_at' => $this->resource->expiresAt?->toIso8601String(),
            'user' => new UserResource($this->resource->user),
        ];
    }
}
