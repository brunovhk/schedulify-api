<?php

declare(strict_types=1);

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Error',
    required: ['message'],
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'The provider already has an appointment at the requested time.'),
        new OA\Property(property: 'code', type: 'string', example: 'slot_unavailable'),
    ],
)]
final class ErrorSchema {}
