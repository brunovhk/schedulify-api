<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Data\Availability;
use App\Data\TimeSlot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @property Availability $resource
 */
#[OA\Schema(
    schema: 'Availability',
    required: ['provider_id', 'service_id', 'date', 'duration_minutes', 'slots'],
    properties: [
        new OA\Property(property: 'provider_id', type: 'integer', example: 2),
        new OA\Property(property: 'service_id', type: 'integer', example: 3),
        new OA\Property(property: 'date', type: 'string', format: 'date', example: '2030-01-07'),
        new OA\Property(property: 'duration_minutes', type: 'integer', example: 45),
        new OA\Property(
            property: 'slots',
            type: 'array',
            items: new OA\Items(
                properties: [
                    new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', example: '2030-01-07T08:00:00+00:00'),
                    new OA\Property(property: 'ends_at', type: 'string', format: 'date-time', example: '2030-01-07T08:45:00+00:00'),
                ],
                type: 'object',
            ),
        ),
    ],
    type: 'object',
)]
final class AvailabilityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'provider_id' => $this->resource->provider->id,
            'service_id' => $this->resource->service->id,
            'date' => $this->resource->date->toDateString(),
            'duration_minutes' => $this->resource->service->duration_minutes,
            'slots' => array_map(static fn (TimeSlot $slot): array => [
                'starts_at' => $slot->start->toIso8601String(),
                'ends_at' => $slot->end->toIso8601String(),
            ], $this->resource->slots),
        ];
    }
}
