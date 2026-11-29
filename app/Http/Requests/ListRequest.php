<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base request for paginated index endpoints: validates `page`, `per_page`
 * and the free-text `search` term, plus any resource-specific filters.
 */
abstract class ListRequest extends FormRequest
{
    public const int DEFAULT_PER_PAGE = 15;

    public const int MAX_PER_PAGE = 100;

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
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            ...$this->filterRules(),
        ];
    }

    /**
     * Resource-specific filter rules.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    abstract protected function filterRules(): array;

    public function perPage(): int
    {
        return $this->integer('per_page', self::DEFAULT_PER_PAGE);
    }

    public function search(): ?string
    {
        $search = $this->string('search')->trim()->toString();

        return $search === '' ? null : $search;
    }

    protected function optionalBoolean(string $key): ?bool
    {
        return $this->has($key) ? $this->boolean($key) : null;
    }

    protected function optionalInteger(string $key): ?int
    {
        return $this->filled($key) ? $this->integer($key) : null;
    }
}
