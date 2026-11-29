<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\NewAppointment;
use App\Data\TimeSlot;
use App\Enums\AppointmentStatus;
use App\Exceptions\Scheduling\AppointmentInPastException;
use App\Exceptions\Scheduling\ClientUnavailableException;
use App\Exceptions\Scheduling\InvalidStatusTransitionException;
use App\Exceptions\Scheduling\OutsideWorkingHoursException;
use App\Exceptions\Scheduling\ProviderInactiveException;
use App\Exceptions\Scheduling\ServiceInactiveException;
use App\Exceptions\Scheduling\ServiceNotOfferedException;
use App\Exceptions\Scheduling\SlotUnavailableException;
use App\Filters\AppointmentFilters;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Provider;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class AppointmentService
{
    private const array RELATIONS = ['provider', 'service', 'client'];

    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly AvailabilityCache $cache,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Appointment>
     */
    public function paginate(AppointmentFilters $filters, int $perPage): LengthAwarePaginator
    {
        return $filters->apply(Appointment::query()->with(self::RELATIONS))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function details(Appointment $appointment): Appointment
    {
        return $appointment->loadMissing(self::RELATIONS);
    }

    /**
     * Books an appointment after enforcing every scheduling rule.
     *
     * The provider row is locked for the duration of the transaction, so two
     * concurrent requests for the same provider are serialized and cannot both
     * pass the overlap check (no double-booking under race conditions).
     *
     * @throws ProviderInactiveException
     * @throws ServiceInactiveException
     * @throws ServiceNotOfferedException
     * @throws AppointmentInPastException
     * @throws OutsideWorkingHoursException
     * @throws SlotUnavailableException
     * @throws ClientUnavailableException
     */
    public function book(NewAppointment $data): Appointment
    {
        $appointment = DB::transaction(function () use ($data): Appointment {
            $provider = Provider::query()->whereKey($data->providerId)->lockForUpdate()->firstOrFail();
            $service = Service::query()->whereKey($data->serviceId)->firstOrFail();
            $client = Client::query()->whereKey($data->clientId)->firstOrFail();

            $this->availability->assertBookable($provider, $service);

            $slot = TimeSlot::startingAt($data->startsAt->startOfMinute(), $service->duration_minutes);

            $this->assertInFuture($slot);
            $this->assertWithinWorkingHours($provider, $slot);
            $this->assertProviderIsFree($provider, $slot);
            $this->assertClientIsFree($client, $slot);

            return Appointment::query()->create([
                'provider_id' => $provider->id,
                'service_id' => $service->id,
                'client_id' => $client->id,
                'starts_at' => $slot->start,
                'ends_at' => $slot->end,
                'status' => AppointmentStatus::Scheduled,
                'notes' => $data->notes,
            ]);
        });

        $this->cache->invalidate($appointment->provider_id);

        return $appointment->load(self::RELATIONS);
    }

    /**
     * Moves the appointment to a new status, following the lifecycle rules of
     * {@see AppointmentStatus}. Outcomes (completed, no-show) are only allowed
     * once the appointment has started.
     *
     * @throws InvalidStatusTransitionException
     */
    public function updateStatus(Appointment $appointment, AppointmentStatus $target): Appointment
    {
        $updated = DB::transaction(function () use ($appointment, $target): Appointment {
            $current = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if (! $current->status->canTransitionTo($target)) {
                throw InvalidStatusTransitionException::between($current->status, $target);
            }

            $isOutcome = $target === AppointmentStatus::Completed || $target === AppointmentStatus::NoShow;

            if ($isOutcome && $current->starts_at->isFuture()) {
                throw InvalidStatusTransitionException::notStartedYet($target);
            }

            $current->update(['status' => $target]);

            return $current;
        });

        $this->cache->invalidate($updated->provider_id);

        return $updated->load(self::RELATIONS);
    }

    private function assertInFuture(TimeSlot $slot): void
    {
        if (! $slot->start->greaterThan(CarbonImmutable::now())) {
            throw new AppointmentInPastException;
        }
    }

    private function assertWithinWorkingHours(Provider $provider, TimeSlot $slot): void
    {
        $workingDay = $this->availability->workingDayFor($provider, $slot->start);

        if ($workingDay === null || ! $workingDay->accommodates($slot)) {
            throw new OutsideWorkingHoursException;
        }
    }

    private function assertProviderIsFree(Provider $provider, TimeSlot $slot): void
    {
        if ($provider->appointments()->blockingSlot()->overlapping($slot)->exists()) {
            throw new SlotUnavailableException;
        }
    }

    private function assertClientIsFree(Client $client, TimeSlot $slot): void
    {
        if ($client->appointments()->blockingSlot()->overlapping($slot)->exists()) {
            throw new ClientUnavailableException;
        }
    }
}
