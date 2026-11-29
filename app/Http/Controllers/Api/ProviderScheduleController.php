<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProviderSchedule\ReplaceProviderScheduleRequest;
use App\Http\Resources\ProviderScheduleResource;
use App\Models\Provider;
use App\Models\ProviderSchedule;
use App\Services\ProviderScheduleService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

final class ProviderScheduleController extends Controller
{
    public function __construct(
        private readonly ProviderScheduleService $scheduleService,
    ) {}

    #[OA\Get(
        path: '/api/providers/{provider}/schedules',
        operationId: 'listProviderSchedules',
        summary: 'Get the weekly working hours of a provider',
        security: [['bearerAuth' => []]],
        tags: ['Schedules'],
        parameters: [
            new OA\Parameter(name: 'provider', description: 'Provider ID', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Weekly schedule ordered from Monday to Sunday', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/ProviderSchedule'))])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function index(Provider $provider): AnonymousResourceCollection
    {
        $this->authorize('viewAny', [ProviderSchedule::class, $provider]);

        return ProviderScheduleResource::collection($this->scheduleService->forProvider($provider));
    }

    #[OA\Put(
        path: '/api/providers/{provider}/schedules',
        operationId: 'replaceProviderSchedules',
        description: 'Admin only. Atomic and idempotent. Rejected with 409 if upcoming appointments would fall outside the new hours.',
        summary: 'Replace the weekly working hours of a provider',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ReplaceProviderScheduleRequest')),
        tags: ['Schedules'],
        parameters: [
            new OA\Parameter(name: 'provider', description: 'Provider ID', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Updated weekly schedule', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/ProviderSchedule'))])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 409, description: 'Upcoming appointments would be stranded', content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'The new working hours leave 2 upcoming appointment(s) outside the schedule. Reschedule or cancel them first.', 'code' => 'schedule_conflict'])),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function update(ReplaceProviderScheduleRequest $request, Provider $provider): AnonymousResourceCollection
    {
        $this->authorize('update', [ProviderSchedule::class, $provider]);

        return ProviderScheduleResource::collection(
            $this->scheduleService->replace($provider, $request->workingDays()),
        );
    }
}
