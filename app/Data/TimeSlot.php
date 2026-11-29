<?php

declare(strict_types=1);

namespace App\Data;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Half-open time interval [start, end).
 */
final readonly class TimeSlot
{
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {
        if (! $end->greaterThan($start)) {
            throw new InvalidArgumentException('A time slot must end after it starts.');
        }
    }

    public static function startingAt(CarbonImmutable $start, int $minutes): self
    {
        return new self($start, $start->addMinutes($minutes));
    }

    /**
     * Two half-open intervals overlap when each starts before the other ends,
     * so back-to-back slots (10:00-10:30 and 10:30-11:00) do not overlap.
     */
    public function overlaps(self $other): bool
    {
        return $this->start->lessThan($other->end) && $other->start->lessThan($this->end);
    }

    public function contains(self $other): bool
    {
        return $other->start->greaterThanOrEqualTo($this->start) && $other->end->lessThanOrEqualTo($this->end);
    }

    public function durationInMinutes(): int
    {
        return (int) $this->start->diffInMinutes($this->end);
    }
}
