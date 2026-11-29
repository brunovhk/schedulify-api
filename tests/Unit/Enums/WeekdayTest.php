<?php

declare(strict_types=1);

namespace Tests\Unit\Enums;

use App\Enums\Weekday;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

final class WeekdayTest extends TestCase
{
    public function test_values_follow_iso_8601_numbering(): void
    {
        $this->assertSame(1, Weekday::Monday->value);
        $this->assertSame(7, Weekday::Sunday->value);
        $this->assertCount(7, Weekday::cases());
    }

    public function test_values_match_carbon_iso_day_of_week(): void
    {
        $monday = Carbon::parse('2030-01-07'); // a Monday

        foreach (Weekday::cases() as $offset => $weekday) {
            $this->assertSame($weekday->value, $monday->copy()->addDays($offset)->dayOfWeekIso);
        }
    }

    public function test_label_is_the_english_day_name(): void
    {
        $this->assertSame('Monday', Weekday::Monday->label());
        $this->assertSame('Sunday', Weekday::Sunday->label());
    }

    public function test_is_weekend(): void
    {
        $this->assertTrue(Weekday::Saturday->isWeekend());
        $this->assertTrue(Weekday::Sunday->isWeekend());
        $this->assertFalse(Weekday::Friday->isWeekend());
        $this->assertFalse(Weekday::Monday->isWeekend());
    }
}
