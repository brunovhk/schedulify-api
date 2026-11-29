<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Service\ListServicesRequest;
use App\Http\Requests\Service\StoreServiceRequest;
use App\Http\Requests\Service\UpdateServiceRequest;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use App\Services\ServiceCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class ServiceController extends Controller
{
    public function __construct(
        private readonly ServiceCatalogService $catalog,
    ) {}

    public function index(ListServicesRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Service::class);

        return ServiceResource::collection(
            $this->catalog->paginate($request->filters(), $request->perPage()),
        );
    }

    public function store(StoreServiceRequest $request): JsonResponse
    {
        $this->authorize('create', Service::class);

        $service = $this->catalog->create($request->serviceAttributes());

        return (new ServiceResource($service))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Service $service): ServiceResource
    {
        $this->authorize('view', $service);

        return new ServiceResource($service);
    }

    public function update(UpdateServiceRequest $request, Service $service): ServiceResource
    {
        $this->authorize('update', $service);

        return new ServiceResource($this->catalog->update($service, $request->serviceAttributes()));
    }

    public function destroy(Service $service): Response
    {
        $this->authorize('delete', $service);

        $this->catalog->delete($service);

        return response()->noContent();
    }
}
