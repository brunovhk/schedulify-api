<?php

declare(strict_types=1);

namespace App\Http\Requests\Service;

use App\Models\Service;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

/**
 * Partial update: every field is optional, but validated when present.
 */
#[OA\Schema(
    schema: 'UpdateServiceRequest',
    description: 'Partial update: send only the fields to change.',
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Reiki'),
        new OA\Property(property: 'description', type: 'string', maxLength: 2000, nullable: true),
        new OA\Property(property: 'duration_minutes', description: 'Multiple of 5, between 5 and 480', type: 'integer', maximum: 480, minimum: 5, example: 45),
        new OA\Property(property: 'price_cents', type: 'integer', maximum: 10000000, minimum: 0, example: 6500),
        new OA\Property(property: 'is_active', type: 'boolean', example: false),
    ],
    type: 'object',
)]
final class UpdateServiceRequest extends StoreServiceRequest
{
    public function rules(): array
    {
        $service = $this->route('service');

        return [
            'name' => [
                'sometimes', 'required', 'string', 'max:255',
                Rule::unique('services', 'name')->ignore($service instanceof Service ? $service->id : null),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'duration_minutes' => ['sometimes', 'required', ...$this->durationRules()],
            'price_cents' => ['sometimes', 'required', ...$this->priceRules()],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
