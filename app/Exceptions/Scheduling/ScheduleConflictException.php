<?php

declare(strict_types=1);

namespace App\Exceptions\Scheduling;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

final class ScheduleConflictException extends DomainException
{
    public static function withUpcomingAppointments(int $count): self
    {
        return new self(sprintf(
            'The new working hours leave %d upcoming appointment(s) outside the schedule. Reschedule or cancel them first.',
            $count,
        ));
    }

    public function status(): int
    {
        return Response::HTTP_CONFLICT;
    }

    public function errorCode(): string
    {
        return 'schedule_conflict';
    }
}
