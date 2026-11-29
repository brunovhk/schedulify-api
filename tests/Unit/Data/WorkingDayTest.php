<?php

declare(strict_types=1);

namespace Tests\Unit\Data;

use App\Data\WorkingDay;
use App\Enums\Weekday;
use PHPUnit\Framework\TestCase;

final class WorkingDayTest extends TestCase
{
    public function test_to_attributes_normalizes_times_to_storage_format(): void
    {
        $day = new WorkingDay(Weekday::Tuesday, '09:00', '18:00', '12:30', '13:30');

        $this->assertSame([
            'day_of_week' => 2,
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
            'break_start' => '12:30:00',
            'break_end' => '13:30:00',
        ], $day->toAttributes());
    }

    public function test_to_attributes_keeps_null_breaks_and_full_precision_times(): void
    {
        $day = new WorkingDay(Weekday::Friday, '08:00:00', '12:00');

        $attributes = $day->toAttributes();

        $this->assertSame('08:00:00', $attributes['start_time']);
        $this->assertNull($attributes['break_start']);
        $this->assertNull($attributes['break_end']);
    }
}
