<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\TimeSlot;
use App\Enums\AppointmentStatus;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $provider_id
 * @property int $service_id
 * @property int $client_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property AppointmentStatus $status
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Provider $provider
 * @property-read Service $service
 * @property-read Client $client
 */
#[Fillable(['provider_id', 'service_id', 'client_id', 'starts_at', 'ends_at', 'status', 'notes'])]
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'scheduled',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => AppointmentStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Appointments whose status occupies the provider's time (scheduled or confirmed).
     *
     * @param  Builder<self>  $query
     */
    public function scopeBlockingSlot(Builder $query): void
    {
        $query->whereIn('status', array_map(
            static fn (AppointmentStatus $status): string => $status->value,
            AppointmentStatus::slotBlocking(),
        ));
    }

    /**
     * Appointments overlapping the half-open interval [start, end).
     *
     * @param  Builder<self>  $query
     */
    public function scopeOverlapping(Builder $query, TimeSlot $slot): void
    {
        $query->where('starts_at', '<', $slot->end)->where('ends_at', '>', $slot->start);
    }

    public function timeSlot(): TimeSlot
    {
        return new TimeSlot($this->starts_at->toImmutable(), $this->ends_at->toImmutable());
    }
}
