<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ResourceInUseException;
use App\Filters\ProviderFilters;
use App\Models\Provider;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class ProviderService
{
    /**
     * @return LengthAwarePaginator<int, Provider>
     */
    public function paginate(ProviderFilters $filters, int $perPage): LengthAwarePaginator
    {
        return $filters->apply(Provider::query()->with('services'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function details(Provider $provider): Provider
    {
        return $provider->loadMissing('services');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>|null  $serviceIds
     */
    public function create(array $attributes, ?array $serviceIds = null): Provider
    {
        return DB::transaction(function () use ($attributes, $serviceIds): Provider {
            $provider = Provider::query()->create($attributes);

            if ($serviceIds !== null) {
                $provider->services()->sync($serviceIds);
            }

            return $provider->load('services');
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>|null  $serviceIds  null keeps the current services untouched
     */
    public function update(Provider $provider, array $attributes, ?array $serviceIds = null): Provider
    {
        return DB::transaction(function () use ($provider, $attributes, $serviceIds): Provider {
            $provider->update($attributes);

            if ($serviceIds !== null) {
                $provider->services()->sync($serviceIds);
            }

            return $provider->load('services');
        });
    }

    /**
     * @throws ResourceInUseException when the provider has appointment history
     */
    public function delete(Provider $provider): void
    {
        if ($provider->appointments()->exists()) {
            throw new ResourceInUseException(
                'This provider has appointments and cannot be deleted. Deactivate it instead.',
            );
        }

        $provider->delete();
    }
}
