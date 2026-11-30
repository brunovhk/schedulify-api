<?php

declare(strict_types=1);

namespace App\Exceptions\Scheduling;

use App\Enums\AppointmentStatus;
use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

final class AppointmentNotReschedulableException extends DomainException
{
    public static function inStatus(AppointmentStatus $status): self
    {
        return new self(sprintf(
            'A "%s" appointment cannot be rescheduled. Only scheduled or confirmed appointments can.',
            $status->value,
        ));
    }

    public function status(): int
    {
        return Response::HTTP_UNPROCESSABLE_ENTITY;
    }

    public function errorCode(): string
    {
        return 'appointment_not_reschedulable';
    }
}
