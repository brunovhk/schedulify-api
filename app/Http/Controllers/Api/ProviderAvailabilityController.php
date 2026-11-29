<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Data\Availability;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointment\ShowAvailabilityRequest;
use App\Http\Resources\AvailabilityResource;
use App\Models\Provider;
use App\Services\AvailabilityService;

final class ProviderAvailabilityController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availabilityService,
    ) {}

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
