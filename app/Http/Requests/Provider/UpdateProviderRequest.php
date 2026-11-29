<?php

declare(strict_types=1);

namespace App\Http\Requests\Provider;

use App\Models\Provider;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

/**
 * Partial update: every field is optional, but validated when present.
 */
#[OA\Schema(
    schema: 'UpdateProviderRequest',
    description: 'Partial update. Omit `service_ids` to keep the current services; send `[]` to detach all.',
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Ana Lima'),
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255, example: 'ana.lima@schedulify.test'),
        new OA\Property(property: 'phone', type: 'string', maxLength: 30, nullable: true),
        new OA\Property(property: 'specialty', type: 'string', maxLength: 255, nullable: true),
        new OA\Property(property: 'is_active', type: 'boolean', example: false),
        new OA\Property(property: 'service_ids', type: 'array', items: new OA\Items(type: 'integer'), example: [3]),
    ],
    type: 'object',
)]
final class UpdateProviderRequest extends StoreProviderRequest
{
    public function rules(): array
    {
        $provider = $this->route('provider');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes', 'required', 'string', 'email', 'max:255',
                Rule::unique('providers', 'email')->ignore($provider instanceof Provider ? $provider->id : null),
            ],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'specialty' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'service_ids' => ['sometimes', 'array'],
            'service_ids.*' => ['integer', 'distinct', Rule::exists('services', 'id')],
        ];
    }
}
