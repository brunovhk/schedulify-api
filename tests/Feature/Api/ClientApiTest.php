<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ClientApiTest extends TestCase
{
    use RefreshDatabase;

    private const array CLIENT_STRUCTURE = ['id', 'name', 'email', 'phone', 'notes', 'created_at', 'updated_at'];

    public function test_staff_can_list_and_search_clients(): void
    {
        $this->actingAsStaff();
        Client::factory()->create(['name' => 'Jane Doe', 'phone' => '+1 555 0100']);
        Client::factory()->create(['name' => 'John Roe', 'phone' => '+1 555 0200']);

        $this->getJson('/api/clients?search=0200')
            ->assertOk()
            ->assertJsonStructure(['data' => ['*' => self::CLIENT_STRUCTURE], 'links', 'meta'])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'John Roe');
    }

    public function test_index_rejects_invalid_pagination(): void
    {
        $this->actingAsStaff();

        $this->getJson('/api/clients?per_page=0&page=-1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page', 'page']);
    }

    public function test_guest_cannot_list_clients(): void
    {
        $this->getJson('/api/clients')->assertUnauthorized();
    }

    public function test_staff_can_view_a_client(): void
    {
        $this->actingAsStaff();
        $client = Client::factory()->create();

        $this->getJson("/api/clients/{$client->id}")
            ->assertOk()
            ->assertExactJsonStructure(['data' => self::CLIENT_STRUCTURE])
            ->assertJsonPath('data.email', $client->email);
    }

    public function test_viewing_a_missing_client_returns_404(): void
    {
        $this->actingAsStaff();

        $this->getJson('/api/clients/999')
            ->assertNotFound()
            ->assertJsonPath('message', 'Client not found.');
    }

    public function test_staff_can_register_a_client(): void
    {
        $this->actingAsStaff();

        $this->postJson('/api/clients', [
            'name' => 'Jane Doe',
            'email' => 'Jane@Mail.test',
            'phone' => '+1 555 0100',
            'notes' => 'Prefers morning appointments.',
        ])
            ->assertCreated()
            ->assertJsonStructure(['data' => self::CLIENT_STRUCTURE])
            ->assertJsonPath('data.email', 'jane@mail.test');

        $this->assertDatabaseHas('clients', ['email' => 'jane@mail.test']);
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidClientProvider(): array
    {
        return [
            'missing required fields' => [[], ['name', 'email']],
            'malformed email' => [['name' => 'Jane', 'email' => 'jane'], ['email']],
            'oversized phone' => [['name' => 'Jane', 'email' => 'jane@mail.test', 'phone' => str_repeat('1', 31)], ['phone']],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $errors
     */
    #[DataProvider('invalidClientProvider')]
    public function test_create_validates_input(array $payload, array $errors): void
    {
        $this->actingAsStaff();

        $this->postJson('/api/clients', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errors);
    }

    public function test_create_rejects_a_duplicate_email(): void
    {
        $this->actingAsStaff();
        Client::factory()->create(['email' => 'jane@mail.test']);

        $this->postJson('/api/clients', ['name' => 'Jane', 'email' => 'jane@mail.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_staff_can_update_a_client(): void
    {
        $this->actingAsStaff();
        $client = Client::factory()->create();

        $this->patchJson("/api/clients/{$client->id}", ['notes' => 'Allergic to latex.'])
            ->assertOk()
            ->assertJsonPath('data.notes', 'Allergic to latex.');
    }

    public function test_update_keeps_own_email_but_rejects_another_clients(): void
    {
        $this->actingAsStaff();
        Client::factory()->create(['email' => 'taken@mail.test']);
        $client = Client::factory()->create(['email' => 'mine@mail.test']);

        $this->patchJson("/api/clients/{$client->id}", ['email' => 'mine@mail.test'])->assertOk();

        $this->patchJson("/api/clients/{$client->id}", ['email' => 'taken@mail.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_updating_a_missing_client_returns_404(): void
    {
        $this->actingAsStaff();

        $this->patchJson('/api/clients/999', ['name' => 'X'])->assertNotFound();
    }

    public function test_admin_can_delete_a_client_without_appointments(): void
    {
        $this->actingAsAdmin();
        $client = Client::factory()->create();

        $this->deleteJson("/api/clients/{$client->id}")->assertNoContent();

        $this->assertModelMissing($client);
    }

    public function test_deleting_a_client_with_appointments_returns_409(): void
    {
        $this->actingAsAdmin();
        $client = Client::factory()->create();
        Appointment::factory()->for($client)->create();

        $this->deleteJson("/api/clients/{$client->id}")
            ->assertConflict()
            ->assertJsonPath('code', 'resource_in_use');
    }

    public function test_staff_cannot_delete_a_client(): void
    {
        $this->actingAsStaff();
        $client = Client::factory()->create();

        $this->deleteJson("/api/clients/{$client->id}")->assertForbidden();

        $this->assertModelExists($client);
    }
}
