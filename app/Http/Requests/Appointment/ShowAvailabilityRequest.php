<?php

declare(strict_types=1);

namespace App\Http\Requests\Appointment;

use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ShowAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $horizon = CarbonImmutable::today()->addDays(config()->integer('scheduling.booking_horizon_days', 90));

        return [
            'date' => [
                'required', 'date_format:Y-m-d',
                'after_or_equal:today',
                'before_or_equal:'.$horizon->toDateString(),
            ],
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')],
        ];
    }

    public function day(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $this->string('date')->toString())?->startOfDay()
            ?? CarbonImmutable::today();
    }

    public function service(): Service
    {
        return Service::query()->whereKey($this->integer('service_id'))->firstOrFail();
    }
}
