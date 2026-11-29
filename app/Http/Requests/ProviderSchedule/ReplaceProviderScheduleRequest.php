<?php

declare(strict_types=1);

namespace App\Http\Requests\ProviderSchedule;

use App\Data\WorkingDay;
use App\Enums\Weekday;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Replaces a provider's whole weekly schedule. Days omitted from the payload
 * become days off; an empty `schedules` array clears the schedule entirely.
 */
final class ReplaceProviderScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'schedules' => ['present', 'array', 'max:7'],
            'schedules.*' => ['array:day_of_week,start_time,end_time,break_start,break_end'],
            'schedules.*.day_of_week' => ['required', 'integer', 'distinct', Rule::enum(Weekday::class)],
            'schedules.*.start_time' => ['required', 'date_format:H:i'],
            'schedules.*.end_time' => ['required', 'date_format:H:i', 'after:schedules.*.start_time'],
            'schedules.*.break_start' => [
                'nullable', 'date_format:H:i', 'required_with:schedules.*.break_end',
                'after:schedules.*.start_time',
            ],
            'schedules.*.break_end' => [
                'nullable', 'date_format:H:i', 'required_with:schedules.*.break_start',
                'after:schedules.*.break_start', 'before:schedules.*.end_time',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'schedules.*.day_of_week.distinct' => 'Each weekday may appear only once.',
            'schedules.*.end_time.after' => 'The end time must be after the start time.',
            'schedules.*.break_start.after' => 'The break must start after the working day starts.',
            'schedules.*.break_end.after' => 'The break must end after it starts.',
            'schedules.*.break_end.before' => 'The break must end before the working day ends.',
        ];
    }

    /**
     * @return list<WorkingDay>
     */
    public function workingDays(): array
    {
        $days = [];

        foreach (array_keys($this->safe()->array('schedules')) as $index) {
            $days[] = new WorkingDay(
                day: Weekday::from($this->integer("schedules.{$index}.day_of_week")),
                startTime: $this->string("schedules.{$index}.start_time")->toString(),
                endTime: $this->string("schedules.{$index}.end_time")->toString(),
                breakStart: $this->filled("schedules.{$index}.break_start")
                    ? $this->string("schedules.{$index}.break_start")->toString()
                    : null,
                breakEnd: $this->filled("schedules.{$index}.break_end")
                    ? $this->string("schedules.{$index}.break_end")->toString()
                    : null,
            );
        }

        return $days;
    }
}
