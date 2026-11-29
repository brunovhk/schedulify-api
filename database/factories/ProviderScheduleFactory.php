<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Provider;
use App\Models\ProviderSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProviderSchedule>
 */
class ProviderScheduleFactory extends Factory
{
    /**
     * Defaults to a Monday 09:00–18:00 shift with a 12:00–13:00 lunch break.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider_id' => Provider::factory(),
            'day_of_week' => 1,
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
            'break_start' => '12:00:00',
            'break_end' => '13:00:00',
        ];
    }

    /**
     * @param  int  $isoDay  ISO-8601 weekday (1 = Monday … 7 = Sunday)
     */
    public function onDay(int $isoDay): static
    {
        return $this->state(fn (array $attributes): array => [
            'day_of_week' => $isoDay,
        ]);
    }

    public function withoutBreak(): static
    {
        return $this->state(fn (array $attributes): array => [
            'break_start' => null,
            'break_end' => null,
        ]);
    }
}
