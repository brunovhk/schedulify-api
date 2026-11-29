<?php

declare(strict_types=1);

namespace App\Exceptions\Auth;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

final class InvalidCredentialsException extends DomainException
{
    public function __construct()
    {
        // Deliberately generic: never reveal whether the email exists.
        parent::__construct('The provided credentials are incorrect.');
    }

    public function status(): int
    {
        return Response::HTTP_UNPROCESSABLE_ENTITY;
    }

    public function errorCode(): string
    {
        return 'invalid_credentials';
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return ['email' => [$this->getMessage()]];
    }
}
