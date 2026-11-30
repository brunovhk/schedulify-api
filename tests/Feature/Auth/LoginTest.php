<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LoginTest extends TestCase
{
    use RefreshDatabase;

    private const string URI = '/api/auth/login';

    public function test_user_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->admin()->create([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'secret-password',
        ]);

        $response = $this->postJson(self::URI, [
            'email' => 'jane@example.com',
            'password' => 'secret-password',
            'device_name' => 'iphone',
        ]);

        $response->assertOk()
            ->assertExactJsonStructure([
                'data' => [
                    'token_type',
                    'access_token',
                    'expires_at',
                    'user' => ['id', 'name', 'email', 'role', 'created_at', 'updated_at'],
                ],
            ])
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email', 'jane@example.com')
            ->assertJsonPath('data.user.role', UserRole::Admin->value)
            ->assertJsonMissingPath('data.user.password');

        $token = PersonalAccessToken::findToken($response->json('data.access_token'));
        $this->assertNotNull($token);
        $this->assertSame('iphone', $token->name);
        $this->assertTrue($token->tokenable?->is($user));
    }

    public function test_token_expires_after_the_configured_lifetime(): void
    {
        $this->travelTo('2030-01-07 09:00:00');
        config(['sanctum.expiration' => 60]);
        $user = User::factory()->create(['password' => 'secret-password']);

        $response = $this->postJson(self::URI, ['email' => $user->email, 'password' => 'secret-password'])
            ->assertOk()
            ->assertJsonPath('data.expires_at', '2030-01-07T10:00:00+00:00');

        $token = PersonalAccessToken::findToken($response->json('data.access_token'));
        $this->assertSame('2030-01-07 10:00:00', $token?->expires_at?->format('Y-m-d H:i:s'));
    }

    public function test_tokens_never_expire_when_expiration_is_disabled(): void
    {
        config(['sanctum.expiration' => null]);
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->postJson(self::URI, ['email' => $user->email, 'password' => 'secret-password'])
            ->assertOk()
            ->assertJsonPath('data.expires_at', null);
    }

    public function test_email_is_case_insensitive_and_trimmed(): void
    {
        User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret-password']);

        $this->postJson(self::URI, ['email' => '  Jane@Example.COM ', 'password' => 'secret-password'])
            ->assertOk();
    }

    public function test_device_name_defaults_to_api(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->postJson(self::URI, ['email' => $user->email, 'password' => 'secret-password'])->assertOk();

        $this->assertSame(['api'], $user->tokens()->pluck('name')->all());
    }

    public function test_wrong_password_is_rejected_with_generic_error(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->postJson(self::URI, ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'The provided credentials are incorrect.',
                'code' => 'invalid_credentials',
                'errors' => ['email' => ['The provided credentials are incorrect.']],
            ]);

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_unknown_email_returns_the_same_error_as_wrong_password(): void
    {
        $this->postJson(self::URI, ['email' => 'nobody@example.com', 'password' => 'secret-password'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_credentials')
            ->assertJsonPath('message', 'The provided credentials are incorrect.');
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidPayloadProvider(): array
    {
        return [
            'empty payload' => [[], ['email', 'password']],
            'malformed email' => [['email' => 'not-an-email', 'password' => 'secret'], ['email']],
            'non-string password' => [['email' => 'jane@example.com', 'password' => ['secret']], ['password']],
            'oversized device name' => [['email' => 'jane@example.com', 'password' => 'secret', 'device_name' => str_repeat('a', 101)], ['device_name']],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $invalidFields
     */
    #[DataProvider('invalidPayloadProvider')]
    public function test_invalid_payload_returns_validation_errors(array $payload, array $invalidFields): void
    {
        $this->postJson(self::URI, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($invalidFields);
    }

    public function test_login_is_throttled_after_five_attempts_per_minute(): void
    {
        $payload = ['email' => 'jane@example.com', 'password' => 'wrong-password'];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(self::URI, $payload)->assertUnprocessable();
        }

        $this->postJson(self::URI, $payload)
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }

    public function test_throttle_is_scoped_per_email(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(self::URI, ['email' => 'attacker-target@example.com', 'password' => 'x']);
        }

        $user = User::factory()->create(['password' => 'secret-password']);

        $this->postJson(self::URI, ['email' => $user->email, 'password' => 'secret-password'])->assertOk();
    }
}
