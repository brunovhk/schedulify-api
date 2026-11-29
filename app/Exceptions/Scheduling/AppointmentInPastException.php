<?php

declare(strict_types=1);

namespace App\Exceptions\Scheduling;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

final class AppointmentInPastException extends DomainException
{
    public function __construct(string $message = 'Appointments cannot be booked in the past.')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return Response::HTTP_UNPROCESSABLE_ENTITY;
    }

    public function errorCode(): string
    {
        return 'appointment_in_past';
    }
}
