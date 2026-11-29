<?php

declare(strict_types=1);

namespace Tests\Unit\Data;

use App\Data\TimeSlot;
use App\Data\WorkingDay;
use App\Enums\Weekday;
use App\Models\ProviderSchedule;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WorkingDayTest extends TestCase
{
    private const string MONDAY = '2030-01-07';

    private static function monday(): WorkingDay
    {
        return new WorkingDay(Weekday::Monday, '09:00', '13:00', '11:00', '11:30');
    }

    private static function slot(string $start, string $end, string $date = self::MONDAY): TimeSlot
    {
        return new TimeSlot(CarbonImmutable::parse("{$date} {$start}"), CarbonImmutable::parse("{$date} {$end}"));
    }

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

    public function test_from_schedule_maps_the_stored_row(): void
    {
        $schedule = new ProviderSchedule([
            'day_of_week' => 3,
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'break_start' => null,
            'break_end' => null,
        ]);

        $day = WorkingDay::fromSchedule($schedule);

        $this->assertSame(Weekday::Wednesday, $day->day);
        $this->assertSame('08:00:00', $day->startTime);
        $this->assertNull($day->breakStart);
    }

    public function test_window_and_break_are_anchored_to_the_given_date(): void
    {
        $date = CarbonImmutable::parse(self::MONDAY);

        $window = self::monday()->windowOn($date);
        $break = self::monday()->breakOn($date);

        $this->assertSame('2030-01-07 09:00', $window->start->format('Y-m-d H:i'));
        $this->assertSame('2030-01-07 13:00', $window->end->format('Y-m-d H:i'));
        $this->assertNotNull($break);
        $this->assertSame('11:00', $break->start->format('H:i'));
        $this->assertSame('11:30', $break->end->format('H:i'));
    }

    public function test_break_is_null_without_a_break(): void
    {
        $day = new WorkingDay(Weekday::Monday, '09:00', '13:00');

        $this->assertNull($day->breakOn(CarbonImmutable::parse(self::MONDAY)));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function accommodationProvider(): array
    {
        return [
            'inside the morning' => ['09:30', '10:30', true],
            'starts exactly at opening' => ['09:00', '09:30', true],
            'ends exactly at closing' => ['12:30', '13:00', true],
            'ends exactly when break starts' => ['10:30', '11:00', true],
            'starts exactly when break ends' => ['11:30', '12:00', true],
            'starts before opening' => ['08:45', '09:15', false],
            'ends after closing' => ['12:45', '13:15', false],
            'overlaps break start' => ['10:45', '11:15', false],
            'overlaps break end' => ['11:15', '11:45', false],
            'spans the whole break' => ['10:30', '12:00', false],
        ];
    }

    #[DataProvider('accommodationProvider')]
    public function test_accommodates_respects_hours_and_break(string $start, string $end, bool $expected): void
    {
        $this->assertSame($expected, self::monday()->accommodates(self::slot($start, $end)));
    }

    public function test_does_not_accommodate_slots_on_another_weekday(): void
    {
        $this->assertFalse(self::monday()->accommodates(self::slot('09:30', '10:00', '2030-01-08')));
    }
}
