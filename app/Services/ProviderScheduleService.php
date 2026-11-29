<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\WorkingDay;
use App\Exceptions\Scheduling\ScheduleConflictException;
use App\Models\Appointment;
use App\Models\Provider;
use App\Models\ProviderSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class ProviderScheduleService
{
    public function __construct(
        private readonly AvailabilityCache $cache,
    ) {}

    /**
     * @return Collection<int, ProviderSchedule>
     */
    public function forProvider(Provider $provider): Collection
    {
        return $provider->schedules()->orderBy('day_of_week')->get();
    }

    /**
     * Atomically replaces the provider's weekly schedule.
     *
     * @param  list<WorkingDay>  $workingDays
     * @return Collection<int, ProviderSchedule>
     *
     * @throws ScheduleConflictException when upcoming appointments would fall outside the new hours
     */
    public function replace(Provider $provider, array $workingDays): Collection
    {
        DB::transaction(function () use ($provider, $workingDays): void {
            Provider::query()->whereKey($provider->id)->lockForUpdate()->first();

            $this->assertUpcomingAppointmentsFit($provider, $workingDays);

            $provider->schedules()->delete();

            $provider->schedules()->createMany(
                array_map(static fn (WorkingDay $day): array => $day->toAttributes(), $workingDays),
            );
        });

        $this->cache->invalidate($provider->id);

        return $this->forProvider($provider);
    }

    /**
     * @param  list<WorkingDay>  $workingDays
     *
     * @throws ScheduleConflictException
     */
    private function assertUpcomingAppointmentsFit(Provider $provider, array $workingDays): void
    {
        $byWeekday = [];

        foreach ($workingDays as $workingDay) {
            $byWeekday[$workingDay->day->value] = $workingDay;
        }

        $conflicts = $provider->appointments()
            ->blockingSlot()
            ->where('starts_at', '>', CarbonImmutable::now())
            ->get(['id', 'starts_at', 'ends_at'])
            ->reject(static function (Appointment $appointment) use ($byWeekday): bool {
                $slot = $appointment->timeSlot();
                $workingDay = $byWeekday[$slot->start->dayOfWeekIso] ?? null;

                return $workingDay !== null && $workingDay->accommodates($slot);
            })
            ->count();

        if ($conflicts > 0) {
            throw ScheduleConflictException::withUpcomingAppointments($conflicts);
        }
    }
}
