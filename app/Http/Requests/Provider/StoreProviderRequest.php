<?php

declare(strict_types=1);

namespace App\Http\Requests\Provider;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProviderRequest extends FormRequest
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
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('providers', 'email')],
            'phone' => ['nullable', 'string', 'max:30'],
            'specialty' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'service_ids' => ['sometimes', 'array'],
            'service_ids.*' => ['integer', 'distinct', Rule::exists('services', 'id')],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => $this->string('email')->trim()->lower()->toString()]);
        }
    }

    /**
     * Validated provider attributes, excluding relationship input.
     *
     * @return array<string, mixed>
     */
    public function providerAttributes(): array
    {
        return $this->safe()->except(['service_ids']);
    }

    /**
     * Services to sync, or null when the client did not send `service_ids`.
     *
     * @return list<int>|null
     */
    public function serviceIds(): ?array
    {
        if (! $this->has('service_ids')) {
            return null;
        }

        return array_values(array_map(intval(...), $this->safe()->array('service_ids')));
    }
}
