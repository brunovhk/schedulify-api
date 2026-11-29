<?php

declare(strict_types=1);

namespace App\Http\Requests\Appointment;

use App\Data\NewAppointment;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'StoreAppointmentRequest',
    required: ['provider_id', 'service_id', 'client_id', 'starts_at'],
    properties: [
        new OA\Property(property: 'provider_id', type: 'integer', example: 2),
        new OA\Property(property: 'service_id', type: 'integer', example: 3),
        new OA\Property(property: 'client_id', type: 'integer', example: 1),
        new OA\Property(property: 'starts_at', description: 'ISO 8601 date-time; any UTC offset is accepted and normalized to UTC. Use a `starts_at` returned by the availability endpoint.', type: 'string', format: 'date-time', example: '2030-01-07T09:00:00+00:00'),
        new OA\Property(property: 'notes', type: 'string', maxLength: 2000, nullable: true, example: 'First visit.'),
    ],
    type: 'object',
)]
final class StoreAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only input shape is validated here; scheduling rules (past dates, working
     * hours, overlaps, inactive entities) live in the AppointmentService.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'provider_id' => ['required', 'integer', Rule::exists('providers', 'id')],
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')],
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')],
            'starts_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function newAppointment(): NewAppointment
    {
        return new NewAppointment(
            providerId: $this->integer('provider_id'),
            serviceId: $this->integer('service_id'),
            clientId: $this->integer('client_id'),
            // Accepts any ISO 8601 offset and normalizes to the application timezone.
            startsAt: CarbonImmutable::parse($this->string('starts_at')->toString())
                ->setTimezone(config()->string('app.timezone')),
            notes: $this->filled('notes') ? $this->string('notes')->toString() : null,
        );
    }
}
