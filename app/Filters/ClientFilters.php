<?php

declare(strict_types=1);

namespace App\Filters;

use App\Models\Client;
use Illuminate\Database\Eloquent\Builder;

final readonly class ClientFilters
{
    public function __construct(
        public ?string $search = null,
    ) {}

    /**
     * @param  Builder<Client>  $query
     * @return Builder<Client>
     */
    public function apply(Builder $query): Builder
    {
        return $query->when($this->search !== null, function (Builder $query): void {
            $term = '%'.$this->search.'%';
            $query->where(fn (Builder $q): Builder => $q
                ->where('name', 'like', $term)
                ->orWhere('email', 'like', $term)
                ->orWhere('phone', 'like', $term));
        });
    }
}
