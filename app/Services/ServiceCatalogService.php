<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ResourceInUseException;
use App\Filters\ServiceFilters;
use App\Models\Service;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Manages the catalog of bookable services (the `Service` model).
 */
final class ServiceCatalogService
{
    /**
     * @return LengthAwarePaginator<int, Service>
     */
    public function paginate(ServiceFilters $filters, int $perPage): LengthAwarePaginator
    {
        return $filters->apply(Service::query())
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Service
    {
        return Service::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Service $service, array $attributes): Service
    {
        $service->update($attributes);

        return $service;
    }

    /**
     * @throws ResourceInUseException when the service has appointment history
     */
    public function delete(Service $service): void
    {
        if ($service->appointments()->exists()) {
            throw new ResourceInUseException(
                'This service has appointments and cannot be deleted. Deactivate it instead.',
            );
        }

        $service->delete();
    }
}
