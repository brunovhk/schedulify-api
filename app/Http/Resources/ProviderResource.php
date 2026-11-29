<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Provider;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin Provider
 */
#[OA\Schema(
    schema: 'Provider',
    required: ['id', 'name', 'email', 'is_active'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 2),
        new OA\Property(property: 'name', type: 'string', example: 'Marcus Reed'),
        new OA\Property(property: 'email', type: 'string', format: 'email', example: 'marcus.reed@schedulify.test'),
        new OA\Property(property: 'phone', type: 'string', nullable: true, example: '+1 (555) 201-1002'),
        new OA\Property(property: 'specialty', type: 'string', nullable: true, example: 'Physiotherapy'),
        new OA\Property(property: 'is_active', type: 'boolean', example: true),
        new OA\Property(property: 'services', description: 'Present when the relation is loaded', type: 'array', items: new OA\Items(ref: '#/components/schemas/Service')),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
final class ProviderResource extends JsonResource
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
            'phone' => $this->phone,
            'specialty' => $this->specialty,
            'is_active' => $this->is_active,
            'services' => ServiceResource::collection($this->whenLoaded('services')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
