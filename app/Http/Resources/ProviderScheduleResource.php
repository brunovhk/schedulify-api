<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\Weekday;
use App\Models\ProviderSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin ProviderSchedule
 */
#[OA\Schema(
    schema: 'ProviderSchedule',
    required: ['id', 'day_of_week', 'day_name', 'start_time', 'end_time'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 6),
        new OA\Property(property: 'day_of_week', description: 'ISO-8601 weekday (1 = Monday, 7 = Sunday)', type: 'integer', maximum: 7, minimum: 1, example: 1),
        new OA\Property(property: 'day_name', type: 'string', example: 'Monday'),
        new OA\Property(property: 'start_time', type: 'string', pattern: '^\\d{2}:\\d{2}$', example: '08:00'),
        new OA\Property(property: 'end_time', type: 'string', pattern: '^\\d{2}:\\d{2}$', example: '17:00'),
        new OA\Property(property: 'break_start', type: 'string', nullable: true, example: '12:00'),
        new OA\Property(property: 'break_end', type: 'string', nullable: true, example: '13:00'),
    ],
    type: 'object',
)]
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
