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
use OpenApi\Attributes as OA;

final class ProviderController extends Controller
{
    public function __construct(
        private readonly ProviderService $providerService,
    ) {}

    #[OA\Get(
        path: '/api/providers',
        operationId: 'listProviders',
        summary: 'List providers',
        security: [['bearerAuth' => []]],
        tags: ['Providers'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
            new OA\Parameter(ref: '#/components/parameters/Search'),
            new OA\Parameter(name: 'is_active', description: 'Filter by active flag', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'service_id', description: 'Only providers offering this service', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Paginated providers', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Provider')),
                new OA\Property(property: 'links', ref: '#/components/schemas/PaginationLinks'),
                new OA\Property(property: 'meta', ref: '#/components/schemas/PaginationMeta'),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function index(ListProvidersRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Provider::class);

        return ProviderResource::collection(
            $this->providerService->paginate($request->filters(), $request->perPage()),
        );
    }

    #[OA\Post(
        path: '/api/providers',
        operationId: 'createProvider',
        description: 'Admin only.',
        summary: 'Create a provider',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/StoreProviderRequest')),
        tags: ['Providers'],
        responses: [
            new OA\Response(response: 201, description: 'Provider created', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Provider')])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function store(StoreProviderRequest $request): JsonResponse
    {
        $this->authorize('create', Provider::class);

        $provider = $this->providerService->create($request->providerAttributes(), $request->serviceIds());

        return (new ProviderResource($provider))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    #[OA\Get(
        path: '/api/providers/{provider}',
        operationId: 'getProvider',
        summary: 'Get a provider with its services',
        security: [['bearerAuth' => []]],
        tags: ['Providers'],
        parameters: [
            new OA\Parameter(name: 'provider', description: 'Provider ID', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Provider', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Provider')])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function show(Provider $provider): ProviderResource
    {
        $this->authorize('view', $provider);

        return new ProviderResource($this->providerService->details($provider));
    }

    #[OA\Patch(
        path: '/api/providers/{provider}',
        operationId: 'updateProvider',
        description: 'Admin only. `PUT` is also accepted.',
        summary: 'Update a provider (partial)',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/UpdateProviderRequest')),
        tags: ['Providers'],
        parameters: [
            new OA\Parameter(name: 'provider', description: 'Provider ID', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Provider updated', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Provider')])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function update(UpdateProviderRequest $request, Provider $provider): ProviderResource
    {
        $this->authorize('update', $provider);

        return new ProviderResource(
            $this->providerService->update($provider, $request->providerAttributes(), $request->serviceIds()),
        );
    }

    #[OA\Delete(
        path: '/api/providers/{provider}',
        operationId: 'deleteProvider',
        description: 'Admin only. Providers with appointment history cannot be deleted; deactivate them instead.',
        summary: 'Delete a provider',
        security: [['bearerAuth' => []]],
        tags: ['Providers'],
        parameters: [
            new OA\Parameter(name: 'provider', description: 'Provider ID', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Provider deleted'),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 409, ref: '#/components/responses/ResourceInUse'),
        ],
    )]
    public function destroy(Provider $provider): Response
    {
        $this->authorize('delete', $provider);

        $this->providerService->delete($provider);

        return response()->noContent();
    }
}
