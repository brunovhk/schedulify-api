<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Provider;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ProviderApiTest extends TestCase
{
    use RefreshDatabase;

    private const array PROVIDER_STRUCTURE = [
        'id', 'name', 'email', 'phone', 'specialty', 'is_active', 'services', 'created_at', 'updated_at',
    ];

    // ----- index -------------------------------------------------------------

    public function test_staff_can_list_providers_with_pagination(): void
    {
        $this->actingAsStaff();
        Provider::factory()->count(3)->create();

        $this->getJson('/api/providers?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => ['*' => self::PROVIDER_STRUCTURE],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2);
    }

    public function test_index_applies_filters(): void
    {
        $this->actingAsStaff();
        $service = Service::factory()->create();
        Provider::factory()->hasAttached($service)->create(['name' => 'Match']);
        Provider::factory()->hasAttached($service)->inactive()->create(['name' => 'Inactive']);
        Provider::factory()->create(['name' => 'No service']);

        $this->getJson("/api/providers?is_active=1&service_id={$service->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Match');
    }

    public function test_index_rejects_invalid_query_parameters(): void
    {
        $this->actingAsStaff();

        $this->getJson('/api/providers?per_page=500&is_active=maybe&service_id=abc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page', 'is_active', 'service_id']);
    }

    public function test_guest_cannot_list_providers(): void
    {
        $this->getJson('/api/providers')->assertUnauthorized();
    }

    // ----- show --------------------------------------------------------------

    public function test_staff_can_view_a_provider_with_services(): void
    {
        $this->actingAsStaff();
        $provider = Provider::factory()->hasAttached(Service::factory()->count(2))->create();

        $this->getJson("/api/providers/{$provider->id}")
            ->assertOk()
            ->assertExactJsonStructure(['data' => [
                ...array_values(array_diff(self::PROVIDER_STRUCTURE, ['services'])),
                'services' => ['*' => [
                    'id', 'name', 'description', 'duration_minutes', 'price_cents', 'price', 'is_active', 'created_at', 'updated_at',
                ]],
            ]])
            ->assertJsonPath('data.id', $provider->id)
            ->assertJsonCount(2, 'data.services');
    }

    public function test_viewing_a_missing_provider_returns_404(): void
    {
        $this->actingAsStaff();

        $this->getJson('/api/providers/999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Provider not found.', 'code' => 'not_found']);
    }

    // ----- store -------------------------------------------------------------

    public function test_admin_can_create_a_provider(): void
    {
        $this->actingAsAdmin();
        $services = Service::factory()->count(2)->create();

        $this->postJson('/api/providers', [
            'name' => 'Ana Lima',
            'email' => '  ANA@Clinic.test ',
            'phone' => '+1 555 0100',
            'specialty' => 'Physiotherapy',
            'service_ids' => $services->modelKeys(),
        ])
            ->assertCreated()
            ->assertJsonStructure(['data' => self::PROVIDER_STRUCTURE])
            ->assertJsonPath('data.email', 'ana@clinic.test')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonCount(2, 'data.services');

        $this->assertDatabaseHas('providers', ['email' => 'ana@clinic.test']);
    }

    public function test_staff_cannot_create_a_provider(): void
    {
        $this->actingAsStaff();

        $this->postJson('/api/providers', ['name' => 'Ana Lima', 'email' => 'ana@clinic.test'])
            ->assertForbidden();

        $this->assertDatabaseCount('providers', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidProviderProvider(): array
    {
        return [
            'missing required fields' => [[], ['name', 'email']],
            'malformed email' => [['name' => 'Ana', 'email' => 'not-an-email'], ['email']],
            'unknown service' => [['name' => 'Ana', 'email' => 'ana@clinic.test', 'service_ids' => [999]], ['service_ids.0']],
            'duplicated service' => [['name' => 'Ana', 'email' => 'ana@clinic.test', 'service_ids' => [1, 1]], ['service_ids.0', 'service_ids.1']],
            'non-boolean flag' => [['name' => 'Ana', 'email' => 'ana@clinic.test', 'is_active' => 'yes please'], ['is_active']],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $errors
     */
    #[DataProvider('invalidProviderProvider')]
    public function test_create_validates_input(array $payload, array $errors): void
    {
        $this->actingAsAdmin();
        Service::factory()->create();

        $this->postJson('/api/providers', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errors);
    }

    public function test_create_rejects_a_duplicate_email(): void
    {
        $this->actingAsAdmin();
        Provider::factory()->create(['email' => 'ana@clinic.test']);

        $this->postJson('/api/providers', ['name' => 'Ana', 'email' => 'ANA@clinic.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    // ----- update ------------------------------------------------------------

    public function test_admin_can_partially_update_a_provider(): void
    {
        $this->actingAsAdmin();
        $service = Service::factory()->create();
        $provider = Provider::factory()->hasAttached($service)->create(['name' => 'Old', 'email' => 'same@clinic.test']);

        $this->patchJson("/api/providers/{$provider->id}", ['name' => 'New', 'email' => 'same@clinic.test', 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.name', 'New')
            ->assertJsonPath('data.is_active', false)
            ->assertJsonCount(1, 'data.services');
    }

    public function test_update_rejects_an_email_taken_by_another_provider(): void
    {
        $this->actingAsAdmin();
        Provider::factory()->create(['email' => 'taken@clinic.test']);
        $provider = Provider::factory()->create();

        $this->patchJson("/api/providers/{$provider->id}", ['email' => 'taken@clinic.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_staff_cannot_update_a_provider(): void
    {
        $this->actingAsStaff();
        $provider = Provider::factory()->create(['name' => 'Original']);

        $this->patchJson("/api/providers/{$provider->id}", ['name' => 'Hacked'])->assertForbidden();

        $this->assertSame('Original', $provider->refresh()->name);
    }

    public function test_updating_a_missing_provider_returns_404(): void
    {
        $this->actingAsAdmin();

        $this->patchJson('/api/providers/999', ['name' => 'X'])->assertNotFound();
    }

    // ----- destroy -----------------------------------------------------------

    public function test_admin_can_delete_a_provider_without_appointments(): void
    {
        $this->actingAsAdmin();
        $provider = Provider::factory()->create();

        $this->deleteJson("/api/providers/{$provider->id}")->assertNoContent();

        $this->assertModelMissing($provider);
    }

    public function test_deleting_a_provider_with_appointments_returns_409(): void
    {
        $this->actingAsAdmin();
        $provider = Provider::factory()->create();
        Appointment::factory()->for($provider)->create();

        $this->deleteJson("/api/providers/{$provider->id}")
            ->assertConflict()
            ->assertJsonPath('code', 'resource_in_use');

        $this->assertModelExists($provider);
    }

    public function test_staff_cannot_delete_a_provider(): void
    {
        $this->actingAsStaff();
        $provider = Provider::factory()->create();

        $this->deleteJson("/api/providers/{$provider->id}")->assertForbidden();

        $this->assertModelExists($provider);
    }

    public function test_guest_cannot_delete_a_provider(): void
    {
        $provider = Provider::factory()->create();

        $this->deleteJson("/api/providers/{$provider->id}")->assertUnauthorized();
    }
}
