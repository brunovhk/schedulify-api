<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\Weekday;
use App\Models\ProviderSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProviderSchedule
 */
final class ProviderScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'day_of_week' => $this->day_of_week,
            'day_name' => Weekday::from($this->day_of_week)->label(),
            'start_time' => self::hoursAndMinutes($this->start_time),
            'end_time' => self::hoursAndMinutes($this->end_time),
            'break_start' => $this->break_start !== null ? self::hoursAndMinutes($this->break_start) : null,
            'break_end' => $this->break_end !== null ? self::hoursAndMinutes($this->break_end) : null,
        ];
    }

    private static function hoursAndMinutes(string $time): string
    {
        return substr($time, 0, 5);
    }
}
