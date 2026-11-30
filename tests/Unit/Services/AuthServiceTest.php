<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Exceptions\Auth\InvalidCredentialsException;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AuthServiceTest extends TestCase
{
    use RefreshDatabase;

    private AuthService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = $this->app->make(AuthService::class);
    }

    public function test_login_issues_a_token_for_valid_credentials(): void
    {
        $user = User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret-password']);

        $issued = $this->service->login('jane@example.com', 'secret-password', 'iphone');

        $this->assertTrue($issued->user->is($user));
        $this->assertNotSame('', $issued->plainTextToken);
        $this->assertSame(['iphone'], $user->tokens()->pluck('name')->all());
        $this->assertTrue(PersonalAccessToken::findToken($issued->plainTextToken)?->tokenable?->is($user));
    }

    public function test_login_sets_the_token_expiration_from_config(): void
    {
        $this->travelTo('2030-01-07 09:00:00.750');
        config(['sanctum.expiration' => 10080]);
        $user = User::factory()->create(['password' => 'secret-password']);

        $issued = $this->service->login($user->email, 'secret-password', 'api');

        $this->assertSame('2030-01-14 09:00:00.000000', $issued->expiresAt?->format('Y-m-d H:i:s.u'));
        $this->assertSame('2030-01-14 09:00:00', $user->tokens()->firstOrFail()->expires_at?->format('Y-m-d H:i:s'));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function disabledExpirationProvider(): array
    {
        return [
            'null' => [null],
            'zero' => [0],
            'negative' => [-5],
        ];
    }

    #[DataProvider('disabledExpirationProvider')]
    public function test_login_issues_non_expiring_tokens_when_expiration_is_disabled(mixed $minutes): void
    {
        config(['sanctum.expiration' => $minutes]);
        $user = User::factory()->create(['password' => 'secret-password']);

        $issued = $this->service->login($user->email, 'secret-password', 'api');

        $this->assertNull($issued->expiresAt);
        $this->assertNull($user->tokens()->firstOrFail()->expires_at);
    }

    public function test_login_rejects_a_wrong_password(): void
    {
        User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret-password']);

        $this->expectException(InvalidCredentialsException::class);

        $this->service->login('jane@example.com', 'wrong-password', 'api');
    }

    public function test_login_rejects_an_unknown_email(): void
    {
        $this->expectException(InvalidCredentialsException::class);

        $this->service->login('nobody@example.com', 'secret-password', 'api');
    }

    public function test_login_replaces_the_previous_token_of_the_same_device(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);

        $first = $this->service->login($user->email, 'secret-password', 'laptop');
        $second = $this->service->login($user->email, 'secret-password', 'laptop');

        $this->assertSame(1, $user->tokens()->count());
        $this->assertNull(PersonalAccessToken::findToken($first->plainTextToken));
        $this->assertNotNull(PersonalAccessToken::findToken($second->plainTextToken));
    }

    public function test_login_keeps_tokens_of_other_devices(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->service->login($user->email, 'secret-password', 'laptop');
        $this->service->login($user->email, 'secret-password', 'phone');

        $this->assertEqualsCanonicalizing(['laptop', 'phone'], $user->tokens()->pluck('name')->all());
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $current = $user->createToken('laptop');
        $other = $user->createToken('phone');

        $this->service->logout($user->withAccessToken($current->accessToken));

        $this->assertNull(PersonalAccessToken::findToken($current->plainTextToken));
        $this->assertNotNull(PersonalAccessToken::findToken($other->plainTextToken));
    }
}
