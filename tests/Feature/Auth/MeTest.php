<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class MeTest extends TestCase
{
    use RefreshDatabase;

    private const string URI = '/api/auth/me';

    public function test_authenticated_user_can_fetch_their_profile(): void
    {
        $user = User::factory()->create(['name' => 'Jane Doe', 'email' => 'jane@example.com']);
        Sanctum::actingAs($user);

        $this->getJson(self::URI)
            ->assertOk()
            ->assertExactJsonStructure([
                'data' => ['id', 'name', 'email', 'role', 'created_at', 'updated_at'],
            ])
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', 'Jane Doe')
            ->assertJsonPath('data.email', 'jane@example.com')
            ->assertJsonPath('data.role', 'staff');
    }

    public function test_real_bearer_token_authenticates_the_request(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson(self::URI)
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_token_stops_working_once_it_expires(): void
    {
        $this->travelTo('2030-01-07 09:00:00');
        config(['sanctum.expiration' => 60]);
        $user = User::factory()->create(['password' => 'secret-password']);
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret-password'])
            ->json('data.access_token');

        $this->travelTo('2030-01-07 09:59:00');
        $this->withToken($token)->getJson(self::URI)->assertOk();

        $this->app['auth']->forgetGuards();
        $this->travelTo('2030-01-07 10:00:01');
        $this->withToken($token)->getJson(self::URI)
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_guest_receives_401(): void
    {
        $this->getJson(self::URI)
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_guest_without_accept_header_still_receives_json_401(): void
    {
        $this->get(self::URI)
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_invalid_token_receives_401(): void
    {
        $this->withToken('1|invalid-token')
            ->getJson(self::URI)
            ->assertUnauthorized();
    }
}
