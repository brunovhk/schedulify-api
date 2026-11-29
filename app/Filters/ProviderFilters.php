<?php

declare(strict_types=1);

namespace App\Filters;

use App\Models\Provider;
use Illuminate\Database\Eloquent\Builder;

final readonly class ProviderFilters
{
    public function __construct(
        public ?string $search = null,
        public ?bool $isActive = null,
        public ?int $serviceId = null,
    ) {}

    /**
     * @param  Builder<Provider>  $query
     * @return Builder<Provider>
     */
    public function apply(Builder $query): Builder
    {
        return $query
            ->when($this->search !== null, function (Builder $query): void {
                $term = '%'.$this->search.'%';
                $query->where(fn (Builder $q): Builder => $q
                    ->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('specialty', 'like', $term));
            })
            ->when($this->isActive !== null, fn (Builder $query): Builder => $query->where('is_active', $this->isActive))
            ->when($this->serviceId !== null, fn (Builder $query): Builder => $query->whereHas(
                'services',
                fn (Builder $q): Builder => $q->whereKey($this->serviceId),
            ));
    }
}
