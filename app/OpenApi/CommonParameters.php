<?php

declare(strict_types=1);

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Reusable query parameters referenced as `#/components/parameters/...`.
 */
#[OA\Parameter(
    parameter: 'Page',
    name: 'page',
    description: 'Page number',
    in: 'query',
    schema: new OA\Schema(type: 'integer', minimum: 1, example: 1),
)]
#[OA\Parameter(
    parameter: 'PerPage',
    name: 'per_page',
    description: 'Items per page (1-100)',
    in: 'query',
    schema: new OA\Schema(type: 'integer', default: 15, maximum: 100, minimum: 1),
)]
#[OA\Parameter(
    parameter: 'Search',
    name: 'search',
    description: 'Free-text search',
    in: 'query',
    schema: new OA\Schema(type: 'string', maxLength: 100),
)]
final class CommonParameters {}
