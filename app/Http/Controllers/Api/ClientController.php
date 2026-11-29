<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\ListClientsRequest;
use App\Http\Requests\Client\StoreClientRequest;
use App\Http\Requests\Client\UpdateClientRequest;
use App\Http\Resources\ClientResource;
use App\Models\Client;
use App\Services\ClientService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use OpenApi\Attributes as OA;

final class ClientController extends Controller
{
    public function __construct(
        private readonly ClientService $clientService,
    ) {}

    #[OA\Get(
        path: '/api/clients',
        operationId: 'listClients',
        description: 'Search matches name, email, or phone.',
        summary: 'List clients',
        security: [['bearerAuth' => []]],
        tags: ['Clients'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
            new OA\Parameter(ref: '#/components/parameters/Search'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Paginated clients', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Client')),
                new OA\Property(property: 'links', ref: '#/components/schemas/PaginationLinks'),
                new OA\Property(property: 'meta', ref: '#/components/schemas/PaginationMeta'),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function index(ListClientsRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Client::class);

        return ClientResource::collection(
            $this->clientService->paginate($request->filters(), $request->perPage()),
        );
    }

    #[OA\Post(
        path: '/api/clients',
        operationId: 'createClient',
        summary: 'Register a client',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/StoreClientRequest')),
        tags: ['Clients'],
        responses: [
            new OA\Response(response: 201, description: 'Client created', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Client')])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function store(StoreClientRequest $request): JsonResponse
    {
        $this->authorize('create', Client::class);

        $client = $this->clientService->create($request->clientAttributes());

        return (new ClientResource($client))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    #[OA\Get(
        path: '/api/clients/{client}',
        operationId: 'getClient',
        summary: 'Get a client',
        security: [['bearerAuth' => []]],
        tags: ['Clients'],
        parameters: [
            new OA\Parameter(name: 'client', description: 'Client ID', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Client', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Client')])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function show(Client $client): ClientResource
    {
        $this->authorize('view', $client);

        return new ClientResource($client);
    }

    #[OA\Patch(
        path: '/api/clients/{client}',
        operationId: 'updateClient',
        description: '`PUT` is also accepted.',
        summary: 'Update a client (partial)',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/UpdateClientRequest')),
        tags: ['Clients'],
        parameters: [
            new OA\Parameter(name: 'client', description: 'Client ID', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Client updated', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Client')])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function update(UpdateClientRequest $request, Client $client): ClientResource
    {
        $this->authorize('update', $client);

        return new ClientResource($this->clientService->update($client, $request->clientAttributes()));
    }

    #[OA\Delete(
        path: '/api/clients/{client}',
        operationId: 'deleteClient',
        description: 'Admin only. Clients with appointment history cannot be deleted.',
        summary: 'Delete a client',
        security: [['bearerAuth' => []]],
        tags: ['Clients'],
        parameters: [
            new OA\Parameter(name: 'client', description: 'Client ID', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), example: 1),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Client deleted'),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 409, ref: '#/components/responses/ResourceInUse'),
        ],
    )]
    public function destroy(Client $client): Response
    {
        $this->authorize('delete', $client);

        $this->clientService->delete($client);

        return response()->noContent();
    }
}
