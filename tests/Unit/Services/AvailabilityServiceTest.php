<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Data\TimeSlot;
use App\Enums\AppointmentStatus;
use App\Exceptions\Scheduling\ProviderInactiveException;
use App\Exceptions\Scheduling\ServiceInactiveException;
use App\Exceptions\Scheduling\ServiceNotOfferedException;
use App\Models\Provider;
use App\Models\Service;
use App\Services\AvailabilityCache;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSchedulingFixtures;
use Tests\TestCase;

final class AvailabilityServiceTest extends TestCase
{
    use BuildsSchedulingFixtures;
    use RefreshDatabase;

    private AvailabilityService $availability;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pinNow();
        $this->availability = $this->app->make(AvailabilityService::class);
    }

    /**
     * @return list<string>
     */
    private function starts(Provider $provider, Service $service, string $date = self::MONDAY): array
    {
        return array_map(
            static fn (TimeSlot $slot): string => $slot->start->format('H:i'),
            $this->availability->availableSlots($provider, $service, CarbonImmutable::parse($date)),
        );
    }

    // ----- slot grid ---------------------------------------------------------

    public function test_offers_every_grid_slot_that_fits_around_the_break(): void
    {
        $service = Service::factory()->lasting(30)->create();
        $provider = $this->bookableProvider($service);

        $this->assertSame(
            ['09:00', '09:15', '09:30', '09:45', '10:00', '10:15', '10:30', '11:30', '11:45', '12:00', '12:15', '12:30'],
            $this->starts($provider, $service),
        );
    }

    public function test_slot_ends_match_the_service_duration(): void
    {
        $service = Service::factory()->lasting(45)->create();
        $provider = $this->bookableProvider($service);

        $slots = $this->availability->availableSlots($provider, $service, $this->monday());

        foreach ($slots as $slot) {
            $this->assertSame(45, $slot->durationInMinutes());
        }

        $this->assertNotEmpty($slots);
        $last = $slots[count($slots) - 1];
        $this->assertSame('12:15', $last->start->format('H:i'));
        $this->assertSame('13:00', $last->end->format('H:i'), 'Last slot must end exactly at closing time.');
    }

    public function test_respects_the_configured_slot_interval(): void
    {
        config(['scheduling.slot_interval_minutes' => 30]);
        $service = Service::factory()->lasting(30)->create();
        $provider = $this->bookableProvider($service);

        $this->assertSame(['09:00', '09:30', '10:00', '10:30', '11:30', '12:00', '12:30'], $this->starts($provider, $service));
    }

    public function test_works_without_a_break(): void
    {
        $service = Service::factory()->lasting(60)->create();
        $provider = $this->bookableProvider($service, ['break_start' => null, 'break_end' => null, 'end_time' => '11:00:00']);

        $this->assertSame(['09:00', '09:15', '09:30', '09:45', '10:00'], $this->starts($provider, $service));
    }

    public function test_returns_nothing_on_a_day_off(): void
    {
        $service = Service::factory()->lasting(30)->create();
        $provider = $this->bookableProvider($service);

        $this->assertSame([], $this->starts($provider, $service, self::TUESDAY));
    }

    public function test_returns_nothing_when_the_service_is_longer_than_the_working_window(): void
    {
        $service = Service::factory()->lasting(300)->create();
        $provider = $this->bookableProvider($service);

        $this->assertSame([], $this->starts($provider, $service));
    }

    // ----- existing appointments --------------------------------------------

    public function test_excludes_slots_overlapping_booked_appointments_but_allows_back_to_back(): void
    {
        $service = Service::factory()->lasting(30)->create();
        $provider = $this->bookableProvider($service);
        $this->existingAppointment($provider, '09:30', 30); // 09:30-10:00

        $starts = $this->starts($provider, $service);

        $this->assertContains('09:00', $starts, '09:00-09:30 ends exactly when the booking starts.');
        $this->assertNotContains('09:15', $starts);
        $this->assertNotContains('09:30', $starts);
        $this->assertNotContains('09:45', $starts);
        $this->assertContains('10:00', $starts, '10:00 starts exactly when the booking ends.');
    }

    public function test_confirmed_appointments_also_block_slots(): void
    {
        $service = Service::factory()->lasting(30)->create();
        $provider = $this->bookableProvider($service);
        $this->existingAppointment($provider, '09:00', 30, AppointmentStatus::Confirmed);

        $this->assertNotContains('09:00', $this->starts($provider, $service));
    }

    public function test_cancelled_completed_and_no_show_appointments_do_not_block_slots(): void
    {
        $service = Service::factory()->lasting(30)->create();
        $provider = $this->bookableProvider($service);
        $this->existingAppointment($provider, '09:00', 30, AppointmentStatus::Cancelled);
        $this->existingAppointment($provider, '09:30', 30, AppointmentStatus::Completed);
        $this->existingAppointment($provider, '10:00', 30, AppointmentStatus::NoShow);

        $starts = $this->starts($provider, $service);

        $this->assertContains('09:00', $starts);
        $this->assertContains('09:30', $starts);
        $this->assertContains('10:00', $starts);
    }

    public function test_other_providers_appointments_do_not_block_slots(): void
    {
        $service = Service::factory()->lasting(30)->create();
        $provider = $this->bookableProvider($service);
        $this->existingAppointment(Provider::factory()->create(), '09:00', 30);

        $this->assertContains('09:00', $this->starts($provider, $service));
    }

    // ----- time-relative filtering ------------------------------------------

    public function test_never_offers_slots_that_already_started_today(): void
    {
        $this->pinNow(self::MONDAY.' 10:05:00');
        $service = Service::factory()->lasting(30)->create();
        $provider = $this->bookableProvider($service);

        $this->assertSame('10:15', $this->starts($provider, $service)[0]);
    }

    public function test_slot_starting_exactly_now_is_not_offered(): void
    {
        $this->pinNow(self::MONDAY.' 10:00:00');
        $service = Service::factory()->lasting(30)->create();
        $provider = $this->bookableProvider($service);

        $this->assertSame('10:15', $this->starts($provider, $service)[0]);
    }

    public function test_cached_days_are_still_filtered_as_time_passes(): void
    {
        $this->pinNow(self::MONDAY.' 08:00:00');
        $service = Service::factory()->lasting(30)->create();
        $provider = $this->bookableProvider($service);
        $this->assertSame('09:00', $this->starts($provider, $service)[0]);

        $this->pinNow(self::MONDAY.' 12:20:00');

        $this->assertSame(['12:30'], $this->starts($provider, $service));
    }

    // ----- caching -----------------------------------------------------------

    public function test_results_are_cached_until_the_provider_is_invalidated(): void
    {
        $service = Service::factory()->lasting(30)->create();
        $provider = $this->bookableProvider($service);
        $this->assertContains('09:00', $this->starts($provider, $service));

        // Written directly to the database, bypassing the AppointmentService.
        $this->existingAppointment($provider, '09:00', 30);
        $this->assertContains('09:00', $this->starts($provider, $service), 'Stale value expected from cache.');

        $this->app->make(AvailabilityCache::class)->invalidate($provider->id);

        $this->assertNotContains('09:00', $this->starts($provider, $service));
    }

    // ----- bookability -------------------------------------------------------

    public function test_inactive_provider_cannot_be_booked(): void
    {
        $service = Service::factory()->create();
        $provider = $this->bookableProvider($service);
        $provider->update(['is_active' => false]);

        $this->expectException(ProviderInactiveException::class);

        $this->availability->availableSlots($provider, $service, $this->monday());
    }

    public function test_inactive_service_cannot_be_booked(): void
    {
        $service = Service::factory()->inactive()->create();
        $provider = $this->bookableProvider($service);

        $this->expectException(ServiceInactiveException::class);

        $this->availability->availableSlots($provider, $service, $this->monday());
    }

    public function test_service_not_offered_by_the_provider_cannot_be_booked(): void
    {
        $provider = $this->bookableProvider(Service::factory()->create());

        $this->expectException(ServiceNotOfferedException::class);

        $this->availability->assertBookable($provider, Service::factory()->create());
    }

    public function test_assert_bookable_passes_for_active_offered_service(): void
    {
        $service = Service::factory()->create();
        $provider = $this->bookableProvider($service);

        $this->availability->assertBookable($provider, $service);

        $this->addToAssertionCount(1);
    }

    // ----- working day lookup ------------------------------------------------

    public function test_working_day_for_returns_the_schedule_of_that_weekday(): void
    {
        $provider = $this->bookableProvider(Service::factory()->create());

        $workingDay = $this->availability->workingDayFor($provider, $this->monday('15:00'));

        $this->assertNotNull($workingDay);
        $this->assertSame('09:00:00', $workingDay->startTime);
        $this->assertNull($this->availability->workingDayFor($provider, CarbonImmutable::parse(self::TUESDAY)));
    }
}
