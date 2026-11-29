<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin Service
 */
#[OA\Schema(
    schema: 'Service',
    required: ['id', 'name', 'duration_minutes', 'price_cents', 'price', 'is_active'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 3),
        new OA\Property(property: 'name', type: 'string', example: 'Physiotherapy Session'),
        new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Hands-on therapy and guided rehabilitation exercises.'),
        new OA\Property(property: 'duration_minutes', type: 'integer', example: 45),
        new OA\Property(property: 'price_cents', description: 'Price in cents', type: 'integer', example: 9000),
        new OA\Property(property: 'price', description: 'Formatted price with two decimals', type: 'string', example: '90.00'),
        new OA\Property(property: 'is_active', type: 'boolean', example: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
final class ServiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'duration_minutes' => $this->duration_minutes,
            'price_cents' => $this->price_cents,
            'price' => number_format($this->price_cents / 100, 2, '.', ''),
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
