<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Appointment\ListAppointmentsRequest;
use App\Http\Requests\Appointment\RescheduleAppointmentRequest;
use App\Http\Requests\Appointment\StoreAppointmentRequest;
use App\Http\Requests\Appointment\UpdateAppointmentStatusRequest;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Services\AppointmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use OpenApi\Attributes as OA;

final class AppointmentController extends Controller
{
    public function __construct(
        private readonly AppointmentService $appointmentService,
    ) {}

    #[OA\Get(
        path: '/api/appointments',
        operationId: 'listAppointments',
        description: 'Ordered chronologically.',
        summary: 'List appointments',
        security: [['bearerAuth' => []]],
        tags: ['Appointments'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
            new OA\Parameter(name: 'date', description: 'Day (YYYY-MM-DD)', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'provider_id', description: 'Filter by provider', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'client_id', description: 'Filter by client', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', description: 'Filter by status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['scheduled', 'confirmed', 'completed', 'cancelled', 'no_show'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Paginated appointments', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Appointment')),
                new OA\Property(property: 'links', ref: '#/components/schemas/PaginationLinks'),
                new OA\Property(property: 'meta', ref: '#/components/schemas/PaginationMeta'),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function index(ListAppointmentsRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Appointment::class);

        return AppointmentResource::collection(
            $this->appointmentService->paginate($request->filters(), $request->perPage()),
        );
    }

    #[OA\Post(
        path: '/api/appointments',
        operationId: 'bookAppointment',
        description: 'Concurrency-safe: bookings for the same provider are serialized, so a slot can never be booked twice.',
        summary: 'Book an appointment',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/StoreAppointmentRequest')),
        tags: ['Appointments'],
        responses: [
            new OA\Response(response: 201, description: 'Appointment booked', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Appointment')])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 409, description: 'The provider or the client is already booked at that time', content: new OA\JsonContent(
                ref: '#/components/schemas/Error',
                examples: [
                    new OA\Examples(example: 'slot_unavailable', summary: 'slot_unavailable', value: ['message' => 'The provider already has an appointment at the requested time.', 'code' => 'slot_unavailable']),
                    new OA\Examples(example: 'client_unavailable', summary: 'client_unavailable', value: ['message' => 'The client already has an appointment at the requested time.', 'code' => 'client_unavailable']),
                ],
            )),
            new OA\Response(response: 422, description: 'Invalid input or a scheduling rule was violated', content: new OA\JsonContent(
                ref: '#/components/schemas/Error',
                examples: [
                    new OA\Examples(example: 'appointment_in_past', summary: 'appointment_in_past', value: ['message' => 'Appointments cannot be booked in the past.', 'code' => 'appointment_in_past']),
                    new OA\Examples(example: 'outside_working_hours', summary: 'outside_working_hours', value: ['message' => 'The requested time is outside the provider\'s working hours.', 'code' => 'outside_working_hours']),
                    new OA\Examples(example: 'provider_inactive', summary: 'provider_inactive', value: ['message' => 'The selected provider is inactive and cannot be booked.', 'code' => 'provider_inactive']),
                    new OA\Examples(example: 'service_inactive', summary: 'service_inactive', value: ['message' => 'The selected service is inactive and cannot be booked.', 'code' => 'service_inactive']),
                    new OA\Examples(example: 'service_not_offered', summary: 'service_not_offered', value: ['message' => 'The selected provider does not offer this service.', 'code' => 'service_not_offered']),
                ],
            )),
        ],
    )]
    public function store(StoreAppointmentRequest $request): JsonResponse
    {
        $this->authorize('create', Appointment::class);

        $appointment = $this->appointmentService->book($request->newAppointment());

        return (new AppointmentResource($appointment))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    #[OA\Get(
        path: '/api/appointments/{appointment}',
        operationId: 'getAppointment',
        summary: 'Get an appointment',
        security: [['bearerAuth' => []]],
        tags: ['Appointments'],
        parameters: [
            new OA\Parameter(name: 'appointment', description: 'Appointment ID', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Appointment', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Appointment')])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function show(Appointment $appointment): AppointmentResource
    {
        $this->authorize('view', $appointment);

        return new AppointmentResource($this->appointmentService->details($appointment));
    }

    #[OA\Patch(
        path: '/api/appointments/{appointment}/reschedule',
        operationId: 'rescheduleAppointment',
        description: 'Moves a scheduled or confirmed appointment to a new start time with the same provider, service, and client. Every booking rule applies to the new slot (the appointment does not conflict with itself). A confirmed appointment goes back to "scheduled" so the new time can be confirmed again.',
        summary: 'Reschedule an appointment',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/RescheduleAppointmentRequest')),
        tags: ['Appointments'],
        parameters: [
            new OA\Parameter(name: 'appointment', description: 'Appointment ID', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Appointment rescheduled', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Appointment')])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 409, description: 'The provider or the client is already booked at the new time', content: new OA\JsonContent(
                ref: '#/components/schemas/Error',
                examples: [
                    new OA\Examples(example: 'slot_unavailable', summary: 'slot_unavailable', value: ['message' => 'The provider already has an appointment at the requested time.', 'code' => 'slot_unavailable']),
                    new OA\Examples(example: 'client_unavailable', summary: 'client_unavailable', value: ['message' => 'The client already has an appointment at the requested time.', 'code' => 'client_unavailable']),
                ],
            )),
            new OA\Response(response: 422, description: 'Invalid input, the appointment cannot be rescheduled, or a scheduling rule was violated', content: new OA\JsonContent(
                ref: '#/components/schemas/Error',
                examples: [
                    new OA\Examples(example: 'appointment_not_reschedulable', summary: 'appointment_not_reschedulable', value: ['message' => 'A "completed" appointment cannot be rescheduled. Only scheduled or confirmed appointments can.', 'code' => 'appointment_not_reschedulable']),
                    new OA\Examples(example: 'appointment_in_past', summary: 'appointment_in_past', value: ['message' => 'Appointments cannot be booked in the past.', 'code' => 'appointment_in_past']),
                    new OA\Examples(example: 'outside_working_hours', summary: 'outside_working_hours', value: ['message' => 'The requested time is outside the provider\'s working hours.', 'code' => 'outside_working_hours']),
                ],
            )),
        ],
    )]
    public function reschedule(RescheduleAppointmentRequest $request, Appointment $appointment): AppointmentResource
    {
        $this->authorize('reschedule', $appointment);

        return new AppointmentResource($this->appointmentService->reschedule($appointment, $request->startsAt()));
    }

    #[OA\Patch(
        path: '/api/appointments/{appointment}/status',
        operationId: 'updateAppointmentStatus',
        description: 'Allowed: scheduled → confirmed | cancelled; confirmed → completed | cancelled | no_show. Outcomes (completed, no_show) only after the appointment starts. Marking a no-show is admin-only.',
        summary: 'Change the status of an appointment',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/UpdateAppointmentStatusRequest')),
        tags: ['Appointments'],
        parameters: [
            new OA\Parameter(name: 'appointment', description: 'Appointment ID', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Status updated', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Appointment')])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, description: 'Invalid status or transition', content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'An appointment cannot move from "scheduled" to "completed".', 'code' => 'invalid_status_transition'])),
        ],
    )]
    public function updateStatus(UpdateAppointmentStatusRequest $request, Appointment $appointment): AppointmentResource
    {
        $status = $request->status();

        $this->authorize('updateStatus', [$appointment, $status]);

        return new AppointmentResource($this->appointmentService->updateStatus($appointment, $status));
    }
}
