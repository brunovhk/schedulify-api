<?php

declare(strict_types=1);

namespace App\Exceptions\Scheduling;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

final class OutsideWorkingHoursException extends DomainException
{
    public function __construct(string $message = 'The requested time is outside the provider\'s working hours.')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return Response::HTTP_UNPROCESSABLE_ENTITY;
    }

    public function errorCode(): string
    {
        return 'outside_working_hours';
    }
}
