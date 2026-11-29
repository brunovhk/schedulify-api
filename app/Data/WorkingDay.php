<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\Weekday;
use App\Models\ProviderSchedule;
use Carbon\CarbonImmutable;

/**
 * Working hours of a provider for one weekday. Times use the "H:i" format.
 */
final readonly class WorkingDay
{
    public function __construct(
        public Weekday $day,
        public string $startTime,
        public string $endTime,
        public ?string $breakStart = null,
        public ?string $breakEnd = null,
    ) {}

    public static function fromSchedule(ProviderSchedule $schedule): self
    {
        return new self(
            day: Weekday::from($schedule->day_of_week),
            startTime: $schedule->start_time,
            endTime: $schedule->end_time,
            breakStart: $schedule->break_start,
            breakEnd: $schedule->break_end,
        );
    }

    /**
     * @return array{day_of_week: int, start_time: string, end_time: string, break_start: string|null, break_end: string|null}
     */
    public function toAttributes(): array
    {
        return [
            'day_of_week' => $this->day->value,
            'start_time' => self::toStorageTime($this->startTime),
            'end_time' => self::toStorageTime($this->endTime),
            'break_start' => $this->breakStart !== null ? self::toStorageTime($this->breakStart) : null,
            'break_end' => $this->breakEnd !== null ? self::toStorageTime($this->breakEnd) : null,
        ];
    }

    /**
     * The working window on the given calendar date.
     */
    public function windowOn(CarbonImmutable $date): TimeSlot
    {
        return new TimeSlot(
            $date->setTimeFromTimeString($this->startTime),
            $date->setTimeFromTimeString($this->endTime),
        );
    }

    /**
     * The break on the given calendar date, if any.
     */
    public function breakOn(CarbonImmutable $date): ?TimeSlot
    {
        if ($this->breakStart === null || $this->breakEnd === null) {
            return null;
        }

        return new TimeSlot(
            $date->setTimeFromTimeString($this->breakStart),
            $date->setTimeFromTimeString($this->breakEnd),
        );
    }

    /**
     * Whether the slot falls on this weekday, inside working hours, and clear of the break.
     */
    public function accommodates(TimeSlot $slot): bool
    {
        if ($slot->start->dayOfWeekIso !== $this->day->value) {
            return false;
        }

        $date = $slot->start->startOfDay();

        if (! $this->windowOn($date)->contains($slot)) {
            return false;
        }

        return ! ($this->breakOn($date)?->overlaps($slot) ?? false);
    }

    private static function toStorageTime(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
