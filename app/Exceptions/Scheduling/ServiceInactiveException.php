<?php

declare(strict_types=1);

namespace App\Exceptions\Scheduling;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

final class ServiceInactiveException extends DomainException
{
    public function __construct()
    {
        parent::__construct('The selected service is inactive and cannot be booked.');
    }

    public function status(): int
    {
        return Response::HTTP_UNPROCESSABLE_ENTITY;
    }

    public function errorCode(): string
    {
        return 'service_inactive';
    }
}
