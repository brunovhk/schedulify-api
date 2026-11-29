<?php

declare(strict_types=1);

namespace App\Http\Requests\Client;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'StoreClientRequest',
    required: ['name', 'email'],
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Jane Doe'),
        new OA\Property(property: 'email', description: 'Unique; normalized to lowercase', type: 'string', format: 'email', maxLength: 255, example: 'jane.doe@example.com'),
        new OA\Property(property: 'phone', type: 'string', maxLength: 30, nullable: true, example: '+1 (555) 010-0100'),
        new OA\Property(property: 'notes', type: 'string', maxLength: 2000, nullable: true, example: 'Prefers morning appointments.'),
    ],
    type: 'object',
)]
class StoreClientRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('clients', 'email')],
            'phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => $this->string('email')->trim()->lower()->toString()]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function clientAttributes(): array
    {
        return $this->validated();
    }
}
