<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Base class for business-rule violations.
 *
 * Renders the standard API error envelope:
 * { "message": string, "code": string, "errors"?: object }
 */
abstract class DomainException extends RuntimeException
{
    /**
     * HTTP status code returned to the client (e.g. 409, 422).
     */
    abstract public function status(): int;

    /**
     * Stable, machine-readable error identifier (e.g. "slot_unavailable").
     */
    abstract public function errorCode(): string;

    /**
     * Field-level error details, keyed by attribute name.
     *
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return [];
    }

    public function render(): JsonResponse
    {
        $payload = [
            'message' => $this->getMessage(),
            'code' => $this->errorCode(),
        ];

        if ($this->errors() !== []) {
            $payload['errors'] = $this->errors();
        }

        return new JsonResponse($payload, $this->status());
    }
}
