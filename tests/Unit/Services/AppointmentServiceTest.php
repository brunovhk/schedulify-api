<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Data\NewAppointment;
use App\Data\TimeSlot;
use App\Enums\AppointmentStatus;
use App\Exceptions\Scheduling\AppointmentInPastException;
use App\Exceptions\Scheduling\AppointmentNotReschedulableException;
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
use App\Services\AppointmentService;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsSchedulingFixtures;
use Tests\TestCase;

final class AppointmentServiceTest extends TestCase
{
    use BuildsSchedulingFixtures;
    use RefreshDatabase;

    private AppointmentService $appointments;

    private Service $service;

    private Provider $provider;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pinNow();
        $this->appointments = $this->app->make(AppointmentService::class);
        $this->service = Service::factory()->lasting(30)->create();
        $this->provider = $this->bookableProvider($this->service);
        $this->client = Client::factory()->create();
    }

    private function book(string $time, ?Client $client = null, ?Provider $provider = null, ?Service $service = null, string $date = self::MONDAY): Appointment
    {
        return $this->appointments->book(new NewAppointment(
            providerId: ($provider ?? $this->provider)->id,
            serviceId: ($service ?? $this->service)->id,
            clientId: ($client ?? $this->client)->id,
            startsAt: CarbonImmutable::parse("{$date} {$time}"),
            notes: 'Booked by test',
        ));
    }

    // ----- happy path --------------------------------------------------------

    public function test_books_an_appointment_derived_from_the_service_duration(): void
    {
        $appointment = $this->book('09:30');

        $this->assertSame(AppointmentStatus::Scheduled, $appointment->status);
        $this->assertSame('2030-01-07 09:30', $appointment->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2030-01-07 10:00', $appointment->ends_at->format('Y-m-d H:i'));
        $this->assertSame('Booked by test', $appointment->notes);
        $this->assertTrue($appointment->relationLoaded('provider'));
        $this->assertTrue($appointment->relationLoaded('service'));
        $this->assertTrue($appointment->relationLoaded('client'));
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_truncates_seconds_from_the_requested_start(): void
    {
        $appointment = $this->book('09:30:42');

        $this->assertSame('09:30:00', $appointment->starts_at->format('H:i:s'));
    }

    public function test_booking_invalidates_cached_availability(): void
    {
        $availability = $this->app->make(AvailabilityService::class);
        $before = $availability->availableSlots($this->provider, $this->service, $this->monday());
        $this->assertSame('09:00', $before[0]->start->format('H:i'));

        $this->book('09:00');

        $after = $availability->availableSlots($this->provider, $this->service, $this->monday());
        $this->assertSame('09:30', $after[0]->start->format('H:i'));
    }

    // ----- past dates --------------------------------------------------------

    public function test_rejects_bookings_in_the_past(): void
    {
        $this->expectException(AppointmentInPastException::class);

        $this->book('09:00', date: '2029-12-31');
    }

    public function test_rejects_a_booking_starting_exactly_now(): void
    {
        $this->pinNow(self::MONDAY.' 10:00:00');

        $this->expectException(AppointmentInPastException::class);

        $this->book('10:00');
    }

    public function test_accepts_a_booking_one_minute_from_now(): void
    {
        $this->pinNow(self::MONDAY.' 09:59:00');

        $this->assertSame('10:00', $this->book('10:00')->starts_at->format('H:i'));
    }

    // ----- working hours -----------------------------------------------------

    /**
     * @return array<string, array{string}>
     */
    public static function outsideWorkingHoursProvider(): array
    {
        return [
            'before opening' => ['08:45'],
            'ends after closing' => ['12:45'],
            'overlaps break start' => ['10:45'],
            'inside break' => ['11:00'],
            'overlaps break end' => ['11:15'],
        ];
    }

    #[DataProvider('outsideWorkingHoursProvider')]
    public function test_rejects_bookings_outside_working_hours(string $time): void
    {
        $this->expectException(OutsideWorkingHoursException::class);

        $this->book($time);
    }

    public function test_rejects_bookings_on_a_day_off(): void
    {
        $this->expectException(OutsideWorkingHoursException::class);

        $this->book('09:00', date: self::TUESDAY);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function workingHoursBoundaryProvider(): array
    {
        return [
            'starts at opening' => ['09:00'],
            'ends when break starts' => ['10:30'],
            'starts when break ends' => ['11:30'],
            'ends at closing' => ['12:30'],
        ];
    }

    #[DataProvider('workingHoursBoundaryProvider')]
    public function test_accepts_bookings_on_working_hours_boundaries(string $time): void
    {
        $this->assertSame($time, $this->book($time)->starts_at->format('H:i'));
    }

    // ----- inactive entities -------------------------------------------------

    public function test_rejects_inactive_providers(): void
    {
        $this->provider->update(['is_active' => false]);

        $this->expectException(ProviderInactiveException::class);

        $this->book('09:00');
    }

    public function test_rejects_inactive_services(): void
    {
        $this->service->update(['is_active' => false]);

        $this->expectException(ServiceInactiveException::class);

        $this->book('09:00');
    }

    public function test_rejects_services_the_provider_does_not_offer(): void
    {
        $this->expectException(ServiceNotOfferedException::class);

        $this->book('09:00', service: Service::factory()->lasting(30)->create());
    }

    // ----- provider double-booking ------------------------------------------

    /**
     * Existing booking: 10:00-10:30.
     *
     * @return array<string, array{string}>
     */
    public static function overlappingStartProvider(): array
    {
        return [
            'same start' => ['10:00'],
            'starts inside' => ['10:15'],
            'ends inside' => ['09:45'],
        ];
    }

    #[DataProvider('overlappingStartProvider')]
    public function test_prevents_double_booking_the_provider(string $time): void
    {
        $this->book('10:00');

        $this->expectException(SlotUnavailableException::class);

        $this->book($time, Client::factory()->create());
    }

    public function test_prevents_booking_inside_a_longer_existing_appointment(): void
    {
        $this->existingAppointment($this->provider, '09:00', 90); // 09:00-10:30

        $this->expectException(SlotUnavailableException::class);

        $this->book('09:30', Client::factory()->create());
    }

    public function test_prevents_enveloping_an_existing_appointment(): void
    {
        $this->existingAppointment($this->provider, '09:40', 10); // 09:40-09:50
        $longService = Service::factory()->lasting(60)->create();
        $this->provider->services()->attach($longService);

        $this->expectException(SlotUnavailableException::class);

        $this->book('09:30', Client::factory()->create(), service: $longService);
    }

    public function test_allows_back_to_back_appointments(): void
    {
        $this->book('10:00');

        $before = $this->book('09:30', Client::factory()->create());
        $after = $this->book('10:30', Client::factory()->create());

        $this->assertSame('10:00', $before->ends_at->format('H:i'));
        $this->assertSame('10:30', $after->starts_at->format('H:i'));
        $this->assertDatabaseCount('appointments', 3);
    }

    public function test_cancelled_appointments_free_the_slot(): void
    {
        $this->existingAppointment($this->provider, '10:00', 30, AppointmentStatus::Cancelled);

        $this->assertSame('10:00', $this->book('10:00')->starts_at->format('H:i'));
    }

    public function test_other_providers_appointments_do_not_conflict(): void
    {
        $this->existingAppointment(Provider::factory()->create(), '10:00', 30);

        $this->assertSame('10:00', $this->book('10:00')->starts_at->format('H:i'));
    }

    // ----- client double-booking --------------------------------------------

    public function test_prevents_the_client_from_being_in_two_places_at_once(): void
    {
        $otherProvider = $this->bookableProvider($this->service);
        $this->book('10:00', provider: $otherProvider);

        $this->expectException(ClientUnavailableException::class);

        $this->book('10:15');
    }

    public function test_client_may_book_back_to_back_with_different_providers(): void
    {
        $otherProvider = $this->bookableProvider($this->service);
        $this->book('10:00', provider: $otherProvider);

        $this->assertSame('10:30', $this->book('10:30')->starts_at->format('H:i'));
    }

    // ----- status transitions -----------------------------------------------

    public function test_confirms_and_then_cancels_an_appointment(): void
    {
        $appointment = $this->book('10:00');

        $confirmed = $this->appointments->updateStatus($appointment, AppointmentStatus::Confirmed);
        $cancelled = $this->appointments->updateStatus($confirmed, AppointmentStatus::Cancelled);

        $this->assertSame(AppointmentStatus::Confirmed, $confirmed->status);
        $this->assertSame(AppointmentStatus::Cancelled, $cancelled->status);
        $this->assertTrue($cancelled->relationLoaded('client'));
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => 'cancelled']);
    }

    public function test_rejects_transitions_not_allowed_by_the_lifecycle(): void
    {
        $appointment = $this->book('10:00');

        $this->expectException(InvalidStatusTransitionException::class);
        $this->expectExceptionMessage('cannot move from "scheduled" to "completed"');

        $this->appointments->updateStatus($appointment, AppointmentStatus::Completed);
    }

    public function test_final_statuses_cannot_change(): void
    {
        $appointment = $this->existingAppointment($this->provider, '10:00', 30, AppointmentStatus::Cancelled);

        $this->expectException(InvalidStatusTransitionException::class);

        $this->appointments->updateStatus($appointment, AppointmentStatus::Confirmed);
    }

    /**
     * @return array<string, array{AppointmentStatus}>
     */
    public static function outcomeProvider(): array
    {
        return [
            'completed' => [AppointmentStatus::Completed],
            'no-show' => [AppointmentStatus::NoShow],
        ];
    }

    #[DataProvider('outcomeProvider')]
    public function test_outcomes_cannot_be_recorded_before_the_appointment_starts(AppointmentStatus $outcome): void
    {
        $appointment = $this->existingAppointment($this->provider, '10:00', 30, AppointmentStatus::Confirmed);

        $this->expectException(InvalidStatusTransitionException::class);
        $this->expectExceptionMessage('before it starts');

        $this->appointments->updateStatus($appointment, $outcome);
    }

    #[DataProvider('outcomeProvider')]
    public function test_outcomes_can_be_recorded_once_the_appointment_started(AppointmentStatus $outcome): void
    {
        $appointment = $this->existingAppointment($this->provider, '10:00', 30, AppointmentStatus::Confirmed);
        $this->pinNow(self::MONDAY.' 10:00:00');

        $this->assertSame($outcome, $this->appointments->updateStatus($appointment, $outcome)->status);
    }

    public function test_status_is_checked_against_the_latest_persisted_state(): void
    {
        $appointment = $this->book('10:00');
        $stale = Appointment::query()->findOrFail($appointment->id);
        $this->appointments->updateStatus($appointment, AppointmentStatus::Cancelled);

        $this->expectException(InvalidStatusTransitionException::class);

        // $stale still says "scheduled" in memory, but the row is already cancelled.
        $this->appointments->updateStatus($stale, AppointmentStatus::Confirmed);
    }

    public function test_cancelling_frees_the_slot_in_availability(): void
    {
        $availability = $this->app->make(AvailabilityService::class);
        $appointment = $this->book('09:00');
        $this->assertSame('09:30', $availability->availableSlots($this->provider, $this->service, $this->monday())[0]->start->format('H:i'));

        $this->appointments->updateStatus($appointment, AppointmentStatus::Cancelled);

        $this->assertSame('09:00', $availability->availableSlots($this->provider, $this->service, $this->monday())[0]->start->format('H:i'));
    }

    // ----- rescheduling ------------------------------------------------------

    private function reschedule(Appointment $appointment, string $time, string $date = self::MONDAY): Appointment
    {
        return $this->appointments->reschedule($appointment, CarbonImmutable::parse("{$date} {$time}"));
    }

    public function test_reschedules_to_a_new_time_keeping_provider_service_and_client(): void
    {
        $appointment = $this->book('09:00');

        $moved = $this->reschedule($appointment, '12:00:42');

        $this->assertSame($appointment->id, $moved->id);
        $this->assertSame('12:00:00', $moved->starts_at->format('H:i:s'));
        $this->assertSame('12:30', $moved->ends_at->format('H:i'));
        $this->assertSame($this->provider->id, $moved->provider_id);
        $this->assertSame($this->service->id, $moved->service_id);
        $this->assertSame($this->client->id, $moved->client_id);
        $this->assertTrue($moved->relationLoaded('provider'));
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_rescheduling_a_confirmed_appointment_requires_confirming_again(): void
    {
        $appointment = $this->existingAppointment($this->provider, '09:00', 30, AppointmentStatus::Confirmed, $this->client, $this->service);

        $this->assertSame(AppointmentStatus::Scheduled, $this->reschedule($appointment, '10:00')->status);
    }

    public function test_end_time_follows_the_current_service_duration(): void
    {
        $appointment = $this->book('09:00');
        $this->service->update(['duration_minutes' => 45]);

        $this->assertSame('10:45', $this->reschedule($appointment, '10:00')->ends_at->format('H:i'));
    }

    public function test_an_appointment_does_not_conflict_with_its_own_slot(): void
    {
        $appointment = $this->book('10:00'); // 10:00-10:30

        $this->assertSame('10:15', $this->reschedule($appointment, '10:15')->starts_at->format('H:i'));
    }

    public function test_rescheduling_frees_the_old_slot_and_takes_the_new_one(): void
    {
        $availability = $this->app->make(AvailabilityService::class);
        $appointment = $this->book('09:00');
        $starts = fn (): array => array_map(
            static fn (TimeSlot $slot): string => $slot->start->format('H:i'),
            $availability->availableSlots($this->provider, $this->service, $this->monday()),
        );
        $this->assertNotContains('09:00', $starts());

        $this->reschedule($appointment, '12:00');

        $this->assertContains('09:00', $starts());
        $this->assertNotContains('12:00', $starts());
    }

    public function test_cannot_reschedule_onto_another_appointment_of_the_provider(): void
    {
        $appointment = $this->book('09:00');
        $this->existingAppointment($this->provider, '10:00', 30);

        $this->expectException(SlotUnavailableException::class);

        $this->reschedule($appointment, '10:15');
    }

    public function test_cannot_reschedule_onto_another_appointment_of_the_client(): void
    {
        $appointment = $this->book('09:00');
        $this->existingAppointment($this->bookableProvider($this->service), '10:00', 30, client: $this->client);

        $this->expectException(ClientUnavailableException::class);

        $this->reschedule($appointment, '10:00');
    }

    public function test_cannot_reschedule_into_the_past(): void
    {
        $appointment = $this->book('09:00');

        $this->expectException(AppointmentInPastException::class);

        $this->reschedule($appointment, '09:00', '2029-12-31');
    }

    #[DataProvider('outsideWorkingHoursProvider')]
    public function test_cannot_reschedule_outside_working_hours(string $time): void
    {
        $appointment = $this->book('09:00');

        $this->expectException(OutsideWorkingHoursException::class);

        $this->reschedule($appointment, $time);
    }

    public function test_cannot_reschedule_once_the_provider_is_inactive(): void
    {
        $appointment = $this->book('09:00');
        $this->provider->update(['is_active' => false]);

        $this->expectException(ProviderInactiveException::class);

        $this->reschedule($appointment, '10:00');
    }

    public function test_cannot_reschedule_once_the_provider_stops_offering_the_service(): void
    {
        $appointment = $this->book('09:00');
        $this->provider->services()->detach($this->service);

        $this->expectException(ServiceNotOfferedException::class);

        $this->reschedule($appointment, '10:00');
    }

    public function test_cannot_reschedule_once_the_service_is_inactive(): void
    {
        $appointment = $this->book('09:00');
        $this->service->update(['is_active' => false]);

        $this->expectException(ServiceInactiveException::class);

        $this->reschedule($appointment, '10:00');
    }

    /**
     * @return array<string, array{AppointmentStatus}>
     */
    public static function finalStatusProvider(): array
    {
        return [
            'completed' => [AppointmentStatus::Completed],
            'cancelled' => [AppointmentStatus::Cancelled],
            'no-show' => [AppointmentStatus::NoShow],
        ];
    }

    #[DataProvider('finalStatusProvider')]
    public function test_finished_appointments_cannot_be_rescheduled(AppointmentStatus $status): void
    {
        $appointment = $this->existingAppointment($this->provider, '09:00', 30, $status, $this->client);

        $this->expectException(AppointmentNotReschedulableException::class);
        $this->expectExceptionMessage("A \"{$status->value}\" appointment cannot be rescheduled");

        $this->reschedule($appointment, '10:00');
    }

    public function test_reschedule_checks_the_latest_persisted_status(): void
    {
        $appointment = $this->book('09:00');
        $stale = Appointment::query()->findOrFail($appointment->id);
        $this->appointments->updateStatus($appointment, AppointmentStatus::Cancelled);

        $this->expectException(AppointmentNotReschedulableException::class);

        $this->reschedule($stale, '10:00');
    }

    // ----- listing -----------------------------------------------------------

    public function test_paginate_orders_chronologically_with_relations(): void
    {
        $this->existingAppointment($this->provider, '12:00', 30);
        $this->existingAppointment($this->provider, '09:00', 30);

        $page = $this->appointments->paginate(new AppointmentFilters, 15);

        $this->assertSame(['09:00', '12:00'], array_map(
            static fn (Appointment $appointment): string => $appointment->starts_at->format('H:i'),
            $page->items(),
        ));
        $this->assertTrue($page->items()[0]->relationLoaded('provider'));
    }

    public function test_paginate_filters_by_date_provider_client_and_status(): void
    {
        $target = $this->existingAppointment($this->provider, '09:00', 30, AppointmentStatus::Confirmed, $this->client);
        $this->existingAppointment($this->provider, '10:00', 30, AppointmentStatus::Scheduled, $this->client); // other status
        $this->existingAppointment(Provider::factory()->create(), '09:00', 30, AppointmentStatus::Confirmed, $this->client); // other provider
        $this->existingAppointment($this->provider, '11:30', 30, AppointmentStatus::Confirmed); // other client
        Appointment::factory()->for($this->provider)->for($this->client)->withStatus(AppointmentStatus::Confirmed)
            ->startingAt(Carbon::parse(self::TUESDAY.' 09:00'))->create(); // other day

        $page = $this->appointments->paginate(new AppointmentFilters(
            date: CarbonImmutable::parse(self::MONDAY),
            providerId: $this->provider->id,
            clientId: $this->client->id,
            status: AppointmentStatus::Confirmed,
        ), 15);

        $this->assertSame([$target->id], array_map(static fn (Appointment $a): int => $a->id, $page->items()));
    }

    public function test_date_filter_includes_the_whole_day_only(): void
    {
        $this->existingAppointment($this->provider, '00:00', 30);
        $this->existingAppointment($this->provider, '23:30', 30);
        Appointment::factory()->for($this->provider)
            ->startingAt(Carbon::parse(self::TUESDAY.' 00:00'))->create();

        $page = $this->appointments->paginate(new AppointmentFilters(date: CarbonImmutable::parse(self::MONDAY)), 15);

        $this->assertSame(2, $page->total());
    }

    public function test_details_loads_relations(): void
    {
        $appointment = Appointment::query()->findOrFail($this->existingAppointment($this->provider, '09:00', 30)->id);

        $details = $this->appointments->details($appointment);

        $this->assertTrue($details->relationLoaded('provider'));
        $this->assertTrue($details->relationLoaded('service'));
        $this->assertTrue($details->relationLoaded('client'));
        $this->assertInstanceOf(TimeSlot::class, $details->timeSlot());
    }
}
