<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\WorkingDay;
use App\Models\Provider;
use App\Models\ProviderSchedule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class ProviderScheduleService
{
    /**
     * @return Collection<int, ProviderSchedule>
     */
    public function forProvider(Provider $provider): Collection
    {
        return $provider->schedules()->orderBy('day_of_week')->get();
    }

    /**
     * Atomically replaces the provider's weekly schedule.
     *
     * @param  list<WorkingDay>  $workingDays
     * @return Collection<int, ProviderSchedule>
     */
    public function replace(Provider $provider, array $workingDays): Collection
    {
        DB::transaction(function () use ($provider, $workingDays): void {
            $provider->schedules()->delete();

            $provider->schedules()->createMany(
                array_map(static fn (WorkingDay $day): array => $day->toAttributes(), $workingDays),
            );
        });

        return $this->forProvider($provider);
    }
}
