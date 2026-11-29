<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Data\Availability;
use App\Data\TimeSlot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property Availability $resource
 */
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
