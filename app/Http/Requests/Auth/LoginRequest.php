<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'LoginRequest',
    required: ['email', 'password'],
    properties: [
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255, example: 'admin@schedulify.test'),
        new OA\Property(property: 'password', type: 'string', format: 'password', maxLength: 255, example: 'password'),
        new OA\Property(property: 'device_name', description: 'Token name; logging in again from the same device replaces its previous token', type: 'string', default: 'api', maxLength: 100, example: 'postman'),
    ],
    type: 'object',
)]
final class LoginRequest extends FormRequest
{
    public const string DEFAULT_DEVICE_NAME = 'api';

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
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ];
    }

    public function email(): string
    {
        return $this->string('email')->lower()->trim()->toString();
    }

    public function password(): string
    {
        return $this->string('password')->toString();
    }

    public function deviceName(): string
    {
        return $this->string('device_name', self::DEFAULT_DEVICE_NAME)->trim()->toString();
    }
}
