<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin User
 */
#[OA\Schema(
    schema: 'User',
    required: ['id', 'name', 'email', 'role', 'created_at', 'updated_at'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'Demo Admin'),
        new OA\Property(property: 'email', type: 'string', format: 'email', example: 'admin@schedulify.test'),
        new OA\Property(property: 'role', type: 'string', enum: ['admin', 'staff'], example: 'admin'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, example: '2030-01-01T09:00:00+00:00'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, example: '2030-01-01T09:00:00+00:00'),
    ],
    type: 'object',
)]
final class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
