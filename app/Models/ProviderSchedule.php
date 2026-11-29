<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProviderScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Weekly working hours of a provider for a single ISO-8601 weekday
 * (1 = Monday … 7 = Sunday). Times are stored as "H:i:s" strings.
 *
 * @property int $id
 * @property int $provider_id
 * @property int $day_of_week
 * @property string $start_time
 * @property string $end_time
 * @property string|null $break_start
 * @property string|null $break_end
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Provider $provider
 */
#[Fillable(['provider_id', 'day_of_week', 'start_time', 'end_time', 'break_start', 'break_end'])]
class ProviderSchedule extends Model
{
    /** @use HasFactory<ProviderScheduleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function hasBreak(): bool
    {
        return $this->break_start !== null && $this->break_end !== null;
    }
}
