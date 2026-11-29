<?php

declare(strict_types=1);

namespace App\Http\Requests\Client;

use App\Models\Client;
use Illuminate\Validation\Rule;

/**
 * Partial update: every field is optional, but validated when present.
 */
final class UpdateClientRequest extends StoreClientRequest
{
    public function rules(): array
    {
        $client = $this->route('client');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes', 'required', 'string', 'email', 'max:255',
                Rule::unique('clients', 'email')->ignore($client instanceof Client ? $client->id : null),
            ],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
