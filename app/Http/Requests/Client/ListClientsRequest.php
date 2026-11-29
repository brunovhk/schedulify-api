<?php

declare(strict_types=1);

namespace App\Http\Requests\Client;

use App\Filters\ClientFilters;
use App\Http\Requests\ListRequest;

final class ListClientsRequest extends ListRequest
{
    protected function filterRules(): array
    {
        return [];
    }

    public function filters(): ClientFilters
    {
        return new ClientFilters(search: $this->search());
    }
}
