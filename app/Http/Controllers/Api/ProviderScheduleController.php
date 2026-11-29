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

final class ProviderScheduleController extends Controller
{
    public function __construct(
        private readonly ProviderScheduleService $scheduleService,
    ) {}

    public function index(Provider $provider): AnonymousResourceCollection
    {
        $this->authorize('viewAny', [ProviderSchedule::class, $provider]);

        return ProviderScheduleResource::collection($this->scheduleService->forProvider($provider));
    }

    public function update(ReplaceProviderScheduleRequest $request, Provider $provider): AnonymousResourceCollection
    {
        $this->authorize('update', [ProviderSchedule::class, $provider]);

        return ProviderScheduleResource::collection(
            $this->scheduleService->replace($provider, $request->workingDays()),
        );
    }
}
