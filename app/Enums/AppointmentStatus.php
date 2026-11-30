<?php

declare(strict_types=1);

namespace App\Enums;

enum AppointmentStatus: string
{
    case Scheduled = 'scheduled';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::Confirmed => 'Confirmed',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::NoShow => 'No-show',
        };
    }

    /**
     * Statuses this status may transition to.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Scheduled => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Completed, self::Cancelled, self::NoShow],
            self::Completed, self::Cancelled, self::NoShow => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * Whether the status is terminal (no further transitions allowed).
     */
    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /**
     * Whether an appointment in this status occupies the provider's time slot.
     */
    public function blocksTimeSlot(): bool
    {
        return in_array($this, [self::Scheduled, self::Confirmed], true);
    }

    /**
     * Whether an appointment in this status may be moved to another time.
     * Only appointments that still hold a slot can be rescheduled.
     */
    public function canBeRescheduled(): bool
    {
        return $this->blocksTimeSlot();
    }

    /**
     * Statuses that occupy a provider's time slot.
     *
     * @return list<self>
     */
    public static function slotBlocking(): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $status): bool => $status->blocksTimeSlot(),
        ));
    }
}
