<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ResourceInUseException;
use App\Filters\ClientFilters;
use App\Models\Client;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ClientService
{
    /**
     * @return LengthAwarePaginator<int, Client>
     */
    public function paginate(ClientFilters $filters, int $perPage): LengthAwarePaginator
    {
        return $filters->apply(Client::query())
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Client
    {
        return Client::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Client $client, array $attributes): Client
    {
        $client->update($attributes);

        return $client;
    }

    /**
     * @throws ResourceInUseException when the client has appointment history
     */
    public function delete(Client $client): void
    {
        if ($client->appointments()->exists()) {
            throw new ResourceInUseException('This client has appointments and cannot be deleted.');
        }

        $client->delete();
    }
}
