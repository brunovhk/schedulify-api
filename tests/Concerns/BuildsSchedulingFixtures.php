<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Provider;
use App\Models\ProviderSchedule;
use App\Models\Service;
use Carbon\CarbonImmutable;

/**
 * Shared fixtures for scheduling tests.
 *
 * Reference week: Monday 2030-01-07 is a working day (09:00-13:00 with an
 * 11:00-11:30 break); Tuesday 2030-01-08 is a day off. "Now" is pinned to
 * Sunday 2030-01-06 12:00 UTC unless a test travels elsewhere.
 */
trait BuildsSchedulingFixtures
{
    protected const string MONDAY = '2030-01-07';

    protected const string TUESDAY = '2030-01-08';

    protected function pinNow(string $moment = '2030-01-06 12:00:00'): void
    {
        $this->travelTo(CarbonImmutable::parse($moment));
    }

    protected function monday(string $time = '00:00'): CarbonImmutable
    {
        return CarbonImmutable::parse(self::MONDAY.' '.$time);
    }

    /**
     * @param  array<string, mixed>  $schedule
     */
    protected function bookableProvider(Service $service, array $schedule = []): Provider
    {
        $provider = Provider::factory()->hasAttached($service)->create();

        ProviderSchedule::factory()->for($provider)->onDay(1)->create([
            'start_time' => '09:00:00',
            'end_time' => '13:00:00',
            'break_start' => '11:00:00',
            'break_end' => '11:30:00',
            ...$schedule,
        ]);

        return $provider;
    }

    protected function existingAppointment(
        Provider $provider,
        string $start,
        int $minutes,
        AppointmentStatus $status = AppointmentStatus::Scheduled,
        ?Client $client = null,
        ?Service $service = null,
    ): Appointment {
        $startsAt = $this->monday($start);

        return Appointment::factory()
            ->for($provider)
            ->for($client ?? Client::factory()->create())
            ->for($service ?? Service::factory()->lasting($minutes)->create())
            ->withStatus($status)
            ->create(['starts_at' => $startsAt, 'ends_at' => $startsAt->addMinutes($minutes)]);
    }
}
