<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Data\WorkingDay;
use App\Enums\Weekday;
use App\Models\Provider;
use App\Models\ProviderSchedule;
use App\Services\ProviderScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProviderScheduleServiceTest extends TestCase
{
    use RefreshDatabase;

    private ProviderScheduleService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new ProviderScheduleService;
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
}
