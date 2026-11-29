<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\TimeSlot;
use App\Data\WorkingDay;
use App\Exceptions\Scheduling\ProviderInactiveException;
use App\Exceptions\Scheduling\ServiceInactiveException;
use App\Exceptions\Scheduling\ServiceNotOfferedException;
use App\Models\Appointment;
use App\Models\Provider;
use App\Models\ProviderSchedule;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;

final class AvailabilityService
{
    public function __construct(
        private readonly AvailabilityCache $cache,
        private readonly Config $config,
    ) {}

    /**
     * Bookable start times for the service with the provider on the given day.
     * Slots that already started are never returned.
     *
     * @return list<TimeSlot>
     *
     * @throws ProviderInactiveException
     * @throws ServiceInactiveException
     * @throws ServiceNotOfferedException
     */
    public function availableSlots(Provider $provider, Service $service, CarbonImmutable $date): array
    {
        $this->assertBookable($provider, $service);

        $day = $date->startOfDay();

        $slots = $this->cache->remember(
            $provider->id,
            $day,
            $service->duration_minutes,
            fn (): array => $this->computeSlots($provider, $day, $service->duration_minutes),
        );

        // Filtered after the cache so cached days never serve slots that have passed.
        $now = CarbonImmutable::now();

        return array_values(array_filter(
            $slots,
            static fn (TimeSlot $slot): bool => $slot->start->greaterThan($now),
        ));
    }

    /**
     * Ensures the provider and service can take bookings together.
     *
     * @throws ProviderInactiveException
     * @throws ServiceInactiveException
     * @throws ServiceNotOfferedException
     */
    public function assertBookable(Provider $provider, Service $service): void
    {
        if (! $provider->is_active) {
            throw new ProviderInactiveException;
        }

        if (! $service->is_active) {
            throw new ServiceInactiveException;
        }

        if (! $provider->services()->whereKey($service->id)->exists()) {
            throw new ServiceNotOfferedException;
        }
    }

    /**
     * The provider's working day for the weekday of the given date, if they work that day.
     */
    public function workingDayFor(Provider $provider, CarbonImmutable $date): ?WorkingDay
    {
        $schedule = $provider->schedules()->where('day_of_week', $date->dayOfWeekIso)->first();

        return $schedule instanceof ProviderSchedule ? WorkingDay::fromSchedule($schedule) : null;
    }

    /**
     * @return list<TimeSlot>
     */
    private function computeSlots(Provider $provider, CarbonImmutable $day, int $durationMinutes): array
    {
        $workingDay = $this->workingDayFor($provider, $day);

        if ($workingDay === null) {
            return [];
        }

        $window = $workingDay->windowOn($day);
        $busy = $this->busyIntervals($provider, $window);
        $interval = $this->config->integer('scheduling.slot_interval_minutes', 15);

        $slots = [];

        for ($start = $window->start; ; $start = $start->addMinutes($interval)) {
            $candidate = TimeSlot::startingAt($start, $durationMinutes);

            if ($candidate->end->greaterThan($window->end)) {
                break;
            }

            if ($workingDay->accommodates($candidate) && ! $this->collides($candidate, $busy)) {
                $slots[] = $candidate;
            }
        }

        return $slots;
    }

    /**
     * Appointments that occupy the provider's time within the window.
     *
     * @return list<TimeSlot>
     */
    private function busyIntervals(Provider $provider, TimeSlot $window): array
    {
        return array_values($provider->appointments()
            ->blockingSlot()
            ->overlapping($window)
            ->get(['starts_at', 'ends_at'])
            ->map(static fn (Appointment $appointment): TimeSlot => $appointment->timeSlot())
            ->all());
    }

    /**
     * @param  list<TimeSlot>  $busy
     */
    private function collides(TimeSlot $candidate, array $busy): bool
    {
        foreach ($busy as $interval) {
            if ($candidate->overlaps($interval)) {
                return true;
            }
        }

        return false;
    }
}
