<?php

declare(strict_types=1);

namespace App\Exceptions\Scheduling;

use App\Enums\AppointmentStatus;
use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

final class InvalidStatusTransitionException extends DomainException
{
    public static function between(AppointmentStatus $from, AppointmentStatus $to): self
    {
        return new self(sprintf(
            'An appointment cannot move from "%s" to "%s".',
            $from->value,
            $to->value,
        ));
    }

    public static function notStartedYet(AppointmentStatus $to): self
    {
        return new self(sprintf(
            'An appointment cannot be marked as "%s" before it starts.',
            $to->value,
        ));
    }

    public function status(): int
    {
        return Response::HTTP_UNPROCESSABLE_ENTITY;
    }

    public function errorCode(): string
    {
        return 'invalid_status_transition';
    }
}
