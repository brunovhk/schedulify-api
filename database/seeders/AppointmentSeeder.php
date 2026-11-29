<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Provider;
use App\Models\ProviderSchedule;
use App\Models\Service;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Generates a realistic agenda (two weeks back, two weeks ahead) that respects
 * each provider's working hours and breaks, and never double-books a provider.
 */
class AppointmentSeeder extends Seeder
{
    private const int DAYS_BACK = 14;

    private const int DAYS_AHEAD = 14;

    public function run(): void
    {
        $clients = Client::query()->get();
        $now = Carbon::now();

        $providers = Provider::query()->with(['schedules', 'services'])->get();

        foreach ($providers as $provider) {
            $services = $provider->services;

            if ($services->isEmpty()) {
                continue;
            }

            // Inactive providers keep their history but have nothing upcoming.
            $lastDay = $provider->is_active ? self::DAYS_AHEAD : -1;

            for ($offset = -self::DAYS_BACK; $offset <= $lastDay; $offset++) {
                $date = $now->copy()->startOfDay()->addDays($offset);
                $schedule = $provider->schedules->firstWhere('day_of_week', $date->dayOfWeekIso);

                if ($schedule instanceof ProviderSchedule) {
                    $this->seedDay($provider, $schedule, $services, $clients, $date, $now);
                }
            }
        }
    }

    /**
     * @param  Collection<int, Service>  $services
     * @param  Collection<int, Client>  $clients
     */
    private function seedDay(
        Provider $provider,
        ProviderSchedule $schedule,
        Collection $services,
        Collection $clients,
        Carbon $date,
        Carbon $now,
    ): void {
        $cursor = $this->at($date, $schedule->start_time);
        $dayEnd = $this->at($date, $schedule->end_time);
        $breakStart = $schedule->break_start !== null ? $this->at($date, $schedule->break_start) : null;
        $breakEnd = $schedule->break_end !== null ? $this->at($date, $schedule->break_end) : null;

        while ($cursor->lt($dayEnd)) {
            // Leave realistic gaps in the agenda.
            if (fake()->boolean(40)) {
                $cursor->addMinutes(30);

                continue;
            }

            // Discontinued services only appear in the history.
            $bookable = $cursor->lt($now) ? $services : $services->where('is_active', true);

            if ($bookable->isEmpty()) {
                break;
            }

            $service = $bookable->random();
            $endsAt = $cursor->copy()->addMinutes($service->duration_minutes);

            if ($breakStart !== null && $breakEnd !== null && $cursor->lt($breakEnd) && $endsAt->gt($breakStart)) {
                $cursor = $breakEnd->copy();

                continue;
            }

            if ($endsAt->gt($dayEnd)) {
                break;
            }

            Appointment::query()->create([
                'provider_id' => $provider->id,
                'service_id' => $service->id,
                'client_id' => $clients->random()->id,
                'starts_at' => $cursor->copy(),
                'ends_at' => $endsAt,
                'status' => $this->statusFor($cursor, $now),
                'notes' => fake()->optional(0.2)->sentence(),
            ]);

            $cursor = $endsAt;
        }
    }

    private function statusFor(Carbon $startsAt, Carbon $now): AppointmentStatus
    {
        if ($startsAt->lt($now)) {
            return fake()->randomElement([
                ...array_fill(0, 8, AppointmentStatus::Completed),
                AppointmentStatus::NoShow,
                AppointmentStatus::Cancelled,
            ]);
        }

        return fake()->randomElement([
            ...array_fill(0, 6, AppointmentStatus::Scheduled),
            ...array_fill(0, 3, AppointmentStatus::Confirmed),
            AppointmentStatus::Cancelled,
        ]);
    }

    private function at(Carbon $date, string $time): Carbon
    {
        return Carbon::parse($date->toDateString().' '.$time);
    }
}
