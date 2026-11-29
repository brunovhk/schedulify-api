<?php

declare(strict_types=1);

namespace App\Http\Requests\Service;

use App\Models\Service;
use Illuminate\Validation\Rule;

/**
 * Partial update: every field is optional, but validated when present.
 */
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
