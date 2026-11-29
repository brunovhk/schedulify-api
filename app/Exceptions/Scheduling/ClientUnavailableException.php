<?php

declare(strict_types=1);

namespace App\Exceptions\Scheduling;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

final class ClientUnavailableException extends DomainException
{
    public function __construct(string $message = 'The client already has an appointment at the requested time.')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return Response::HTTP_CONFLICT;
    }

    public function errorCode(): string
    {
        return 'client_unavailable';
    }
}
