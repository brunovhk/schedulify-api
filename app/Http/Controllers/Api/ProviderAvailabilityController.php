<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Data\Availability;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointment\ShowAvailabilityRequest;
use App\Http\Resources\AvailabilityResource;
use App\Models\Provider;
use App\Services\AvailabilityService;
use OpenApi\Attributes as OA;

final class ProviderAvailabilityController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availabilityService,
    ) {}

    #[OA\Get(
        path: '/api/providers/{provider}/availability',
        operationId: 'getProviderAvailability',
        description: 'Slots follow a 15-minute grid, fit entirely inside working hours, avoid breaks and existing bookings, and never start in the past. Results are cached in Redis and invalidated on every agenda change.',
        summary: 'List open time slots for a service on a given day',
        security: [['bearerAuth' => []]],
        tags: ['Availability'],
        parameters: [
            new OA\Parameter(name: 'provider', description: 'Provider ID', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1),
            new OA\Parameter(name: 'date', description: 'Day to check (today up to 90 days ahead)', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2030-01-07')),
            new OA\Parameter(name: 'service_id', description: 'Service to book', in: 'query', required: true, schema: new OA\Schema(type: 'integer', example: 3)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Available slots', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Availability')])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, description: 'Invalid query or provider/service cannot be booked', content: new OA\JsonContent(
                ref: '#/components/schemas/Error',
                examples: [
                    new OA\Examples(example: 'provider_inactive', summary: 'provider_inactive', value: ['message' => 'The selected provider is inactive and cannot be booked.', 'code' => 'provider_inactive']),
                    new OA\Examples(example: 'service_inactive', summary: 'service_inactive', value: ['message' => 'The selected service is inactive and cannot be booked.', 'code' => 'service_inactive']),
                    new OA\Examples(example: 'service_not_offered', summary: 'service_not_offered', value: ['message' => 'The selected provider does not offer this service.', 'code' => 'service_not_offered']),
                ],
            )),
        ],
    )]
    public function __invoke(ShowAvailabilityRequest $request, Provider $provider): AvailabilityResource
    {
        $this->authorize('view', $provider);

        $service = $request->service();
        $date = $request->day();

        return new AvailabilityResource(new Availability(
            provider: $provider,
            service: $service,
            date: $date,
            slots: $this->availabilityService->availableSlots($provider, $service, $date),
        ));
    }
}
