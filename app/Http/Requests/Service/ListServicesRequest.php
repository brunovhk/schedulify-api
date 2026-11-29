<?php

declare(strict_types=1);

namespace App\Http\Requests\Service;

use App\Filters\ServiceFilters;
use App\Http\Requests\ListRequest;

final class ListServicesRequest extends ListRequest
{
    protected function filterRules(): array
    {
        return [
            'is_active' => ['sometimes', 'boolean'],
            'provider_id' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function filters(): ServiceFilters
    {
        return new ServiceFilters(
            search: $this->search(),
            isActive: $this->optionalBoolean('is_active'),
            providerId: $this->optionalInteger('provider_id'),
        );
    }
}
