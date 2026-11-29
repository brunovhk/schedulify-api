<?php

declare(strict_types=1);

namespace App\Filters;

use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;

final readonly class ServiceFilters
{
    public function __construct(
        public ?string $search = null,
        public ?bool $isActive = null,
        public ?int $providerId = null,
    ) {}

    /**
     * @param  Builder<Service>  $query
     * @return Builder<Service>
     */
    public function apply(Builder $query): Builder
    {
        return $query
            ->when($this->search !== null, function (Builder $query): void {
                $term = '%'.$this->search.'%';
                $query->where(fn (Builder $q): Builder => $q
                    ->where('name', 'like', $term)
                    ->orWhere('description', 'like', $term));
            })
            ->when($this->isActive !== null, fn (Builder $query): Builder => $query->where('is_active', $this->isActive))
            ->when($this->providerId !== null, fn (Builder $query): Builder => $query->whereHas(
                'providers',
                fn (Builder $q): Builder => $q->whereKey($this->providerId),
            ));
    }
}
