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
    required: ['token_type', 'access_token', 'user'],
    properties: [
        new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
        new OA\Property(property: 'access_token', type: 'string', example: '1|Xk3n9vQ2mB7pL4sR8tY1uW6zA0cD5eF2gH3jK9lN'),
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
            'user' => new UserResource($this->resource->user),
        ];
    }
}
