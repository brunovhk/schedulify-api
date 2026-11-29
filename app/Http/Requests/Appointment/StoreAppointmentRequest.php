<?php

declare(strict_types=1);

namespace App\Http\Requests\Appointment;

use App\Data\NewAppointment;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
