<?php

declare(strict_types=1);

namespace Tests\Unit\Data;

use App\Data\TimeSlot;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimeSlotTest extends TestCase
{
    private static function slot(string $start, string $end): TimeSlot
    {
        return new TimeSlot(CarbonImmutable::parse("2030-01-07 {$start}"), CarbonImmutable::parse("2030-01-07 {$end}"));
    }

    public function test_starting_at_builds_a_slot_of_the_given_length(): void
    {
        $slot = TimeSlot::startingAt(CarbonImmutable::parse('2030-01-07 10:00'), 45);

        $this->assertSame('10:45', $slot->end->format('H:i'));
        $this->assertSame(45, $slot->durationInMinutes());
    }

    public function test_rejects_empty_or_inverted_intervals(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::slot('10:00', '10:00');
    }

    public function test_rejects_intervals_ending_before_they_start(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::slot('11:00', '10:00');
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function overlapProvider(): array
    {
        // Reference slot: 10:00-11:00
        return [
            'identical' => ['10:00', '11:00', true],
            'starts inside' => ['10:30', '11:30', true],
            'ends inside' => ['09:30', '10:30', true],
            'contained' => ['10:15', '10:45', true],
            'enveloping' => ['09:00', '12:00', true],
            'back-to-back before' => ['09:00', '10:00', false],
            'back-to-back after' => ['11:00', '12:00', false],
            'fully before' => ['08:00', '09:00', false],
            'fully after' => ['12:00', '13:00', false],
        ];
    }

    #[DataProvider('overlapProvider')]
    public function test_overlaps_uses_half_open_intervals(string $start, string $end, bool $expected): void
    {
        $reference = self::slot('10:00', '11:00');
        $other = self::slot($start, $end);

        $this->assertSame($expected, $reference->overlaps($other));
        $this->assertSame($expected, $other->overlaps($reference), 'Overlap must be symmetric.');
    }

    public function test_contains_includes_boundaries(): void
    {
        $window = self::slot('09:00', '13:00');

        $this->assertTrue($window->contains(self::slot('09:00', '13:00')));
        $this->assertTrue($window->contains(self::slot('12:30', '13:00')));
        $this->assertFalse($window->contains(self::slot('12:45', '13:15')));
        $this->assertFalse($window->contains(self::slot('08:45', '09:15')));
    }
}
