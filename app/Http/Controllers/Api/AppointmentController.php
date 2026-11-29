<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Appointment\ListAppointmentsRequest;
use App\Http\Requests\Appointment\StoreAppointmentRequest;
use App\Http\Requests\Appointment\UpdateAppointmentStatusRequest;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Services\AppointmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class AppointmentController extends Controller
{
    public function __construct(
        private readonly AppointmentService $appointmentService,
    ) {}

    public function index(ListAppointmentsRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Appointment::class);

        return AppointmentResource::collection(
            $this->appointmentService->paginate($request->filters(), $request->perPage()),
        );
    }

    public function store(StoreAppointmentRequest $request): JsonResponse
    {
        $this->authorize('create', Appointment::class);

        $appointment = $this->appointmentService->book($request->newAppointment());

        return (new AppointmentResource($appointment))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Appointment $appointment): AppointmentResource
    {
        $this->authorize('view', $appointment);

        return new AppointmentResource($this->appointmentService->details($appointment));
    }

    public function updateStatus(UpdateAppointmentStatusRequest $request, Appointment $appointment): AppointmentResource
    {
        $status = $request->status();

        $this->authorize('updateStatus', [$appointment, $status]);

        return new AppointmentResource($this->appointmentService->updateStatus($appointment, $status));
    }
}
