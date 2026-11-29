<?php

declare(strict_types=1);

namespace App\Filters;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final readonly class AppointmentFilters
{
    public function __construct(
        public ?CarbonImmutable $date = null,
        public ?int $providerId = null,
        public ?int $clientId = null,
        public ?AppointmentStatus $status = null,
    ) {}

    /**
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function apply(Builder $query): Builder
    {
        return $query
            // Range on starts_at (instead of DATE(starts_at)) keeps the index usable.
            ->when($this->date !== null, fn (Builder $query): Builder => $query
                ->where('starts_at', '>=', $this->date?->startOfDay())
                ->where('starts_at', '<', $this->date?->startOfDay()->addDay()))
            ->when($this->providerId !== null, fn (Builder $query): Builder => $query->where('provider_id', $this->providerId))
            ->when($this->clientId !== null, fn (Builder $query): Builder => $query->where('client_id', $this->clientId))
            ->when($this->status !== null, fn (Builder $query): Builder => $query->where('status', $this->status?->value));
    }
}
