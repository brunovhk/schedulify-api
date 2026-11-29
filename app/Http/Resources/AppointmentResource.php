<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin Appointment
 */
#[OA\Schema(
    schema: 'Appointment',
    required: ['id', 'status', 'status_label', 'starts_at', 'ends_at', 'duration_minutes'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 128),
        new OA\Property(property: 'status', type: 'string', enum: ['scheduled', 'confirmed', 'completed', 'cancelled', 'no_show'], example: 'scheduled'),
        new OA\Property(property: 'status_label', type: 'string', example: 'Scheduled'),
        new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', example: '2030-01-07T09:00:00+00:00'),
        new OA\Property(property: 'ends_at', type: 'string', format: 'date-time', example: '2030-01-07T09:45:00+00:00'),
        new OA\Property(property: 'duration_minutes', type: 'integer', example: 45),
        new OA\Property(property: 'notes', type: 'string', nullable: true, example: 'First visit.'),
        new OA\Property(property: 'provider', ref: '#/components/schemas/Provider'),
        new OA\Property(property: 'service', ref: '#/components/schemas/Service'),
        new OA\Property(property: 'client', ref: '#/components/schemas/Client'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
final class AppointmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'duration_minutes' => (int) $this->starts_at->diffInMinutes($this->ends_at),
            'notes' => $this->notes,
            'provider' => new ProviderResource($this->whenLoaded('provider')),
            'service' => new ServiceResource($this->whenLoaded('service')),
            'client' => new ClientResource($this->whenLoaded('client')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
