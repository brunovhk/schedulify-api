<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Data\WorkingDay;
use App\Enums\AppointmentStatus;
use App\Enums\Weekday;
use App\Exceptions\Scheduling\ScheduleConflictException;
use App\Models\Provider;
use App\Models\ProviderSchedule;
use App\Models\Service;
use App\Services\AvailabilityService;
use App\Services\ProviderScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSchedulingFixtures;
use Tests\TestCase;

final class ProviderScheduleServiceTest extends TestCase
{
    use BuildsSchedulingFixtures;
    use RefreshDatabase;

    private ProviderScheduleService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pinNow();
        $this->service = $this->app->make(ProviderScheduleService::class);
    }

    public function test_for_provider_returns_only_their_schedules_ordered_by_day(): void
    {
        $provider = Provider::factory()->create();
        ProviderSchedule::factory()->for($provider)->onDay(5)->create();
        ProviderSchedule::factory()->for($provider)->onDay(1)->create();
        ProviderSchedule::factory()->onDay(3)->create(); // another provider

        $days = $this->service->forProvider($provider)->pluck('day_of_week')->all();

        $this->assertSame([1, 5], $days);
    }

    public function test_replace_swaps_the_whole_weekly_schedule(): void
    {
        $provider = Provider::factory()->create();
        ProviderSchedule::factory()->for($provider)->onDay(1)->create();
        ProviderSchedule::factory()->for($provider)->onDay(2)->create();

        $result = $this->service->replace($provider, [
            new WorkingDay(Weekday::Saturday, '08:00', '12:00'),
            new WorkingDay(Weekday::Wednesday, '09:00', '18:00', '12:00', '13:00'),
        ]);

        $this->assertSame([3, 6], $result->pluck('day_of_week')->all());
        $this->assertDatabaseCount('provider_schedules', 2);
        $this->assertDatabaseHas('provider_schedules', [
            'provider_id' => $provider->id,
            'day_of_week' => 3,
            'start_time' => '09:00:00',
            'break_start' => '12:00:00',
        ]);
    }

    public function test_replace_with_no_days_clears_the_schedule(): void
    {
        $provider = Provider::factory()->create();
        ProviderSchedule::factory()->for($provider)->onDay(1)->create();

        $this->assertCount(0, $this->service->replace($provider, []));
        $this->assertDatabaseCount('provider_schedules', 0);
    }

    public function test_replace_does_not_touch_other_providers(): void
    {
        $other = ProviderSchedule::factory()->onDay(1)->create();
        $provider = Provider::factory()->create();

        $this->service->replace($provider, [new WorkingDay(Weekday::Monday, '09:00', '17:00')]);

        $this->assertModelExists($other);
    }

    public function test_replace_refuses_to_strand_upcoming_appointments(): void
    {
        $provider = $this->bookableProvider(Service::factory()->create());
        $this->existingAppointment($provider, '12:00', 30); // Monday 12:00-12:30

        try {
            // Monday now ends at 12:00, so the 12:00 appointment would fall outside.
            $this->service->replace($provider, [new WorkingDay(Weekday::Monday, '09:00', '12:00')]);
            $this->fail('Expected ScheduleConflictException.');
        } catch (ScheduleConflictException $exception) {
            $this->assertSame(409, $exception->status());
            $this->assertSame('schedule_conflict', $exception->errorCode());
            $this->assertStringContainsString('1 upcoming appointment', $exception->getMessage());
        }

        $this->assertSame('13:00:00', $provider->schedules()->firstOrFail()->end_time, 'Schedule must stay untouched.');
    }

    public function test_replace_refuses_to_remove_a_day_with_upcoming_appointments(): void
    {
        $provider = $this->bookableProvider(Service::factory()->create());
        $this->existingAppointment($provider, '09:00', 30);

        $this->expectException(ScheduleConflictException::class);

        $this->service->replace($provider, [new WorkingDay(Weekday::Tuesday, '09:00', '13:00')]);
    }

    public function test_replace_refuses_a_new_break_over_an_upcoming_appointment(): void
    {
        $provider = $this->bookableProvider(Service::factory()->create());
        $this->existingAppointment($provider, '10:00', 30);

        $this->expectException(ScheduleConflictException::class);

        $this->service->replace($provider, [new WorkingDay(Weekday::Monday, '09:00', '13:00', '10:00', '10:30')]);
    }

    public function test_replace_ignores_past_and_non_blocking_appointments(): void
    {
        $provider = $this->bookableProvider(Service::factory()->create());
        $this->existingAppointment($provider, '09:00', 30, AppointmentStatus::Cancelled);
        $this->existingAppointment($provider, '09:30', 30, AppointmentStatus::Completed);
        $this->pinNow(self::MONDAY.' 12:00:00');
        $this->existingAppointment($provider, '10:00', 30); // already in the past

        $this->service->replace($provider, []);

        $this->assertDatabaseCount('provider_schedules', 0);
    }

    public function test_replace_keeps_appointments_that_still_fit(): void
    {
        $provider = $this->bookableProvider(Service::factory()->create());
        $this->existingAppointment($provider, '09:00', 30);

        $result = $this->service->replace($provider, [new WorkingDay(Weekday::Monday, '08:00', '10:00')]);

        $this->assertSame('08:00:00', $result->firstOrFail()->start_time);
    }

    public function test_replace_invalidates_cached_availability(): void
    {
        $service = Service::factory()->lasting(30)->create();
        $provider = $this->bookableProvider($service);
        $availability = $this->app->make(AvailabilityService::class);
        $this->assertSame('09:00', $availability->availableSlots($provider, $service, CarbonImmutable::parse(self::MONDAY))[0]->start->format('H:i'));

        $this->service->replace($provider, [new WorkingDay(Weekday::Monday, '10:00', '12:00')]);

        $this->assertSame('10:00', $availability->availableSlots($provider, $service, CarbonImmutable::parse(self::MONDAY))[0]->start->format('H:i'));
    }
}
