<?php

declare(strict_types=1);

namespace App\Http\Requests\Provider;

use App\Filters\ProviderFilters;
use App\Http\Requests\ListRequest;

final class ListProvidersRequest extends ListRequest
{
    protected function filterRules(): array
    {
        return [
            'is_active' => ['sometimes', 'boolean'],
            'service_id' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function filters(): ProviderFilters
    {
        return new ProviderFilters(
            search: $this->search(),
            isActive: $this->optionalBoolean('is_active'),
            serviceId: $this->optionalInteger('service_id'),
        );
    }
}
