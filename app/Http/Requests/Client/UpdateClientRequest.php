<?php

declare(strict_types=1);

namespace App\Http\Requests\Client;

use App\Models\Client;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

/**
 * Partial update: every field is optional, but validated when present.
 */
#[OA\Schema(
    schema: 'UpdateClientRequest',
    description: 'Partial update: send only the fields to change.',
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 255),
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255),
        new OA\Property(property: 'phone', type: 'string', maxLength: 30, nullable: true, example: '+1 (555) 010-0199'),
        new OA\Property(property: 'notes', type: 'string', maxLength: 2000, nullable: true, example: 'Allergic to latex.'),
    ],
    type: 'object',
)]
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
