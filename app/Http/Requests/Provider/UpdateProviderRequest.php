<?php

declare(strict_types=1);

namespace App\Http\Requests\Provider;

use App\Models\Provider;
use Illuminate\Validation\Rule;

/**
 * Partial update: every field is optional, but validated when present.
 */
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
