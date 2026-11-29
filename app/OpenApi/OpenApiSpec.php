<?php

declare(strict_types=1);

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Global OpenAPI definitions: API info, server, security scheme, and tags.
 */
#[OA\Info(
    version: '1.0.0',
    description: <<<'MD'
        REST API for scheduling appointments between clients and service providers.

        **Authentication:** call `POST /api/auth/login` and send the returned token as
        `Authorization: Bearer <token>` on every other request.

        **Demo accounts:** `admin@schedulify.test` / `password` (admin) and
        `staff@schedulify.test` / `password` (staff).

        **Errors** share one envelope: `{ "message": string, "code"?: string, "errors"?: object }`.
        MD,
    title: 'Schedulify API',
    license: new OA\License(name: 'MIT', identifier: 'MIT'),
)]
#[OA\Server(url: '/', description: 'Same host that serves this documentation')]
#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    description: 'Sanctum personal access token returned by `POST /api/auth/login`.',
    bearerFormat: 'Sanctum',
    scheme: 'bearer',
)]
#[OA\Tag(name: 'Auth', description: 'Token-based authentication')]
#[OA\Tag(name: 'Providers', description: 'Professionals who deliver services')]
#[OA\Tag(name: 'Services', description: 'Catalog of bookable services')]
#[OA\Tag(name: 'Clients', description: 'People who book appointments')]
#[OA\Tag(name: 'Schedules', description: 'Weekly working hours of each provider')]
#[OA\Tag(name: 'Availability', description: 'Open time slots for booking')]
#[OA\Tag(name: 'Appointments', description: 'Booking and appointment lifecycle')]
final class OpenApiSpec {}
