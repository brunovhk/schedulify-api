<?php

declare(strict_types=1);

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'PaginationLinks',
    properties: [
        new OA\Property(property: 'first', type: 'string', format: 'uri', example: 'http://localhost:8000/api/providers?page=1'),
        new OA\Property(property: 'last', type: 'string', format: 'uri', example: 'http://localhost:8000/api/providers?page=3'),
        new OA\Property(property: 'prev', type: 'string', format: 'uri', nullable: true, example: null),
        new OA\Property(property: 'next', type: 'string', format: 'uri', nullable: true, example: 'http://localhost:8000/api/providers?page=2'),
    ],
    type: 'object',
)]
final class PaginationLinksSchema {}
