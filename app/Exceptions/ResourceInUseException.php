<?php

declare(strict_types=1);

namespace App\Exceptions;

use Symfony\Component\HttpFoundation\Response;

/**
 * Thrown when deleting a record that other records still depend on.
 */
final class ResourceInUseException extends DomainException
{
    public function status(): int
    {
        return Response::HTTP_CONFLICT;
    }

    public function errorCode(): string
    {
        return 'resource_in_use';
    }
}
