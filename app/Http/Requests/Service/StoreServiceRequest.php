<?php

declare(strict_types=1);

namespace App\Http\Requests\Service;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'StoreServiceRequest',
    required: ['name', 'duration_minutes', 'price_cents'],
    properties: [
        new OA\Property(property: 'name', description: 'Unique', type: 'string', maxLength: 255, example: 'Reiki'),
        new OA\Property(property: 'description', type: 'string', maxLength: 2000, nullable: true, example: 'Energy healing session.'),
        new OA\Property(property: 'duration_minutes', description: 'Multiple of 5, between 5 and 480', type: 'integer', maximum: 480, minimum: 5, example: 30),
        new OA\Property(property: 'price_cents', type: 'integer', maximum: 10000000, minimum: 0, example: 5000),
        new OA\Property(property: 'is_active', type: 'boolean', default: true, example: true),
    ],
    type: 'object',
)]
class StoreServiceRequest extends FormRequest
{
    public const int MIN_DURATION_MINUTES = 5;

    public const int MAX_DURATION_MINUTES = 480;

    public const int MAX_PRICE_CENTS = 10_000_000;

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
            'name' => ['required', 'string', 'max:255', Rule::unique('services', 'name')],
            'description' => ['nullable', 'string', 'max:2000'],
            'duration_minutes' => ['required', ...$this->durationRules()],
            'price_cents' => ['required', ...$this->priceRules()],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function serviceAttributes(): array
    {
        return $this->validated();
    }

    /**
     * Durations are multiples of 5 minutes so they align with the slot grid.
     *
     * @return list<string>
     */
    protected function durationRules(): array
    {
        return ['integer', 'min:'.self::MIN_DURATION_MINUTES, 'max:'.self::MAX_DURATION_MINUTES, 'multiple_of:5'];
    }

    /**
     * @return list<string>
     */
    protected function priceRules(): array
    {
        return ['integer', 'min:0', 'max:'.self::MAX_PRICE_CENTS];
    }
}
