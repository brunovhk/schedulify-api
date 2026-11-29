<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * ISO-8601 weekday numbering (matches Carbon's `dayOfWeekIso`).
 */
enum Weekday: int
{
    case Monday = 1;
    case Tuesday = 2;
    case Wednesday = 3;
    case Thursday = 4;
    case Friday = 5;
    case Saturday = 6;
    case Sunday = 7;

    public function label(): string
    {
        return $this->name;
    }

    public function isWeekend(): bool
    {
        return $this === self::Saturday || $this === self::Sunday;
    }
}
