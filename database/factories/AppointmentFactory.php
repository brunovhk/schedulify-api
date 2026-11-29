<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Provider;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    /**
     * Defaults to a future appointment whose end time matches the service duration.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider_id' => Provider::factory(),
            'service_id' => Service::factory(),
            'client_id' => Client::factory(),
            'starts_at' => Carbon::now()->addDays(fake()->numberBetween(1, 30))->setTime(10, 0),
            'ends_at' => static fn (array $attributes): Carbon => Carbon::parse($attributes['starts_at'])
                ->addMinutes(Service::query()->whereKey($attributes['service_id'])->firstOrFail()->duration_minutes),
            'status' => AppointmentStatus::Scheduled,
            'notes' => null,
        ];
    }

    public function withStatus(AppointmentStatus $status): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => $status,
        ]);
    }

    public function startingAt(Carbon $startsAt): static
    {
        return $this->state(fn (array $attributes): array => [
            'starts_at' => $startsAt,
        ]);
    }
}
