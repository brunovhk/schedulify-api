<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Provider\ListProvidersRequest;
use App\Http\Requests\Provider\StoreProviderRequest;
use App\Http\Requests\Provider\UpdateProviderRequest;
use App\Http\Resources\ProviderResource;
use App\Models\Provider;
use App\Services\ProviderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class ProviderController extends Controller
{
    public function __construct(
        private readonly ProviderService $providerService,
    ) {}

    public function index(ListProvidersRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Provider::class);

        return ProviderResource::collection(
            $this->providerService->paginate($request->filters(), $request->perPage()),
        );
    }

    public function store(StoreProviderRequest $request): JsonResponse
    {
        $this->authorize('create', Provider::class);

        $provider = $this->providerService->create($request->providerAttributes(), $request->serviceIds());

        return (new ProviderResource($provider))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Provider $provider): ProviderResource
    {
        $this->authorize('view', $provider);

        return new ProviderResource($this->providerService->details($provider));
    }

    public function update(UpdateProviderRequest $request, Provider $provider): ProviderResource
    {
        $this->authorize('update', $provider);

        return new ProviderResource(
            $this->providerService->update($provider, $request->providerAttributes(), $request->serviceIds()),
        );
    }

    public function destroy(Provider $provider): Response
    {
        $this->authorize('delete', $provider);

        $this->providerService->delete($provider);

        return response()->noContent();
    }
}
