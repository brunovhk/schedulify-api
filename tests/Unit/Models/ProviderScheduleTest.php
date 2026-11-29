<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Provider;
use App\Models\ProviderSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProviderScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_belongs_to_provider(): void
    {
        $schedule = ProviderSchedule::factory()->onDay(3)->create();

        $this->assertInstanceOf(Provider::class, $schedule->provider);
        $this->assertSame(3, $schedule->refresh()->day_of_week);
    }

    public function test_has_break_when_both_break_bounds_are_set(): void
    {
        $this->assertTrue(ProviderSchedule::factory()->make()->hasBreak());
        $this->assertFalse(ProviderSchedule::factory()->withoutBreak()->make()->hasBreak());
        $this->assertFalse(ProviderSchedule::factory()->make(['break_end' => null])->hasBreak());
    }
}
