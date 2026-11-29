<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\Weekday;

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

    private static function toStorageTime(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
