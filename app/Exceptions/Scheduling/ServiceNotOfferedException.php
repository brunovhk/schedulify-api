<?php

declare(strict_types=1);

namespace App\Exceptions\Scheduling;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

final class ServiceNotOfferedException extends DomainException
{
    public function __construct()
    {
        parent::__construct('The selected provider does not offer this service.');
    }

    public function status(): int
    {
        return Response::HTTP_UNPROCESSABLE_ENTITY;
    }

    public function errorCode(): string
    {
        return 'service_not_offered';
    }
}
