<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

final class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_logout_revokes_the_current_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('laptop')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertNoContent();

        $this->assertNull(PersonalAccessToken::findToken($token));
    }

    public function test_revoked_token_can_no_longer_access_protected_routes(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('laptop')->plainTextToken;

        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();

        // The guard caches the resolved user per application instance; reset it
        // so the next request authenticates from scratch, as a real client would.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_logout_keeps_tokens_issued_to_other_devices(): void
    {
        $user = User::factory()->create();
        $laptop = $user->createToken('laptop')->plainTextToken;
        $phone = $user->createToken('phone')->plainTextToken;

        $this->withToken($laptop)->postJson('/api/auth/logout')->assertNoContent();
        $this->app['auth']->forgetGuards();

        $this->withToken($phone)->getJson('/api/auth/me')->assertOk();
    }

    public function test_full_login_me_logout_flow(): void
    {
        User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret-password']);

        $token = $this->postJson('/api/auth/login', ['email' => 'jane@example.com', 'password' => 'secret-password'])
            ->assertOk()
            ->json('data.access_token');

        $this->withToken($token)->getJson('/api/auth/me')->assertOk();
        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_guest_cannot_log_out(): void
    {
        $this->postJson('/api/auth/logout')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }
}
