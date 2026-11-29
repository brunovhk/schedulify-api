<?php

declare(strict_types=1);

namespace App\Http\Requests\Appointment;

use App\Enums\AppointmentStatus;
use App\Filters\AppointmentFilters;
use App\Http\Requests\ListRequest;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

final class ListAppointmentsRequest extends ListRequest
{
    protected function filterRules(): array
    {
        return [
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'provider_id' => ['sometimes', 'integer', 'min:1'],
            'client_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::enum(AppointmentStatus::class)],
        ];
    }

    public function filters(): AppointmentFilters
    {
        return new AppointmentFilters(
            date: $this->filled('date')
                ? CarbonImmutable::createFromFormat('Y-m-d', $this->string('date')->toString())?->startOfDay()
                : null,
            providerId: $this->optionalInteger('provider_id'),
            clientId: $this->optionalInteger('client_id'),
            status: $this->enum('status', AppointmentStatus::class),
        );
    }
}
