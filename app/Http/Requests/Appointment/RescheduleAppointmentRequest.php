<?php

declare(strict_types=1);

namespace App\Http\Requests\Appointment;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'RescheduleAppointmentRequest',
    required: ['starts_at'],
    properties: [
        new OA\Property(property: 'starts_at', description: 'New start, ISO 8601; any UTC offset is accepted and normalized to UTC. The end time follows the service duration.', type: 'string', format: 'date-time', example: '2030-01-07T14:00:00+00:00'),
    ],
    type: 'object',
)]
final class RescheduleAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only input shape is validated here; scheduling rules live in the AppointmentService.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'starts_at' => ['required', 'date'],
        ];
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('starts_at')->toString())
            ->setTimezone(config()->string('app.timezone'));
    }
}
