<?php

declare(strict_types=1);

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Reusable error responses referenced as `#/components/responses/...`.
 */
#[OA\Response(
    response: 'Unauthenticated',
    description: 'Missing, invalid, or revoked token',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Unauthenticated.']),
)]
#[OA\Response(
    response: 'Forbidden',
    description: 'The authenticated user is not allowed to perform this action',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'This action is unauthorized.']),
)]
#[OA\Response(
    response: 'NotFound',
    description: 'Resource not found',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Provider not found.', 'code' => 'not_found']),
)]
#[OA\Response(
    response: 'ValidationError',
    description: 'Invalid input',
    content: new OA\JsonContent(ref: '#/components/schemas/ValidationError'),
)]
#[OA\Response(
    response: 'ResourceInUse',
    description: 'The record has appointment history and cannot be deleted',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: [
        'message' => 'This provider has appointments and cannot be deleted. Deactivate it instead.',
        'code' => 'resource_in_use',
    ]),
)]
final class CommonResponses {}
