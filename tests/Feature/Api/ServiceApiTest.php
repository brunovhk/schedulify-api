<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Provider;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ServiceApiTest extends TestCase
{
    use RefreshDatabase;

    private const array SERVICE_STRUCTURE = [
        'id', 'name', 'description', 'duration_minutes', 'price_cents', 'price', 'is_active', 'created_at', 'updated_at',
    ];

    public function test_staff_can_list_services_filtered_by_provider(): void
    {
        $this->actingAsStaff();
        $offered = Service::factory()->create(['name' => 'Offered']);
        Service::factory()->create(['name' => 'Other']);
        $provider = Provider::factory()->hasAttached($offered)->create();

        $this->getJson("/api/services?provider_id={$provider->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => ['*' => self::SERVICE_STRUCTURE], 'links', 'meta'])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Offered');
    }

    public function test_index_filters_by_search_and_active_flag(): void
    {
        $this->actingAsStaff();
        Service::factory()->create(['name' => 'Sports Massage']);
        Service::factory()->inactive()->create(['name' => 'Old Massage']);
        Service::factory()->create(['name' => 'Acupuncture']);

        $this->getJson('/api/services?search=massage&is_active=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Old Massage');
    }

    public function test_guest_cannot_list_services(): void
    {
        $this->getJson('/api/services')->assertUnauthorized();
    }

    public function test_staff_can_view_a_service_with_formatted_price(): void
    {
        $this->actingAsStaff();
        $service = Service::factory()->lasting(45)->create(['price_cents' => 12050]);

        $this->getJson("/api/services/{$service->id}")
            ->assertOk()
            ->assertExactJsonStructure(['data' => self::SERVICE_STRUCTURE])
            ->assertJsonPath('data.duration_minutes', 45)
            ->assertJsonPath('data.price_cents', 12050)
            ->assertJsonPath('data.price', '120.50');
    }

    public function test_viewing_a_missing_service_returns_404(): void
    {
        $this->actingAsStaff();

        $this->getJson('/api/services/999')
            ->assertNotFound()
            ->assertJsonPath('message', 'Service not found.');
    }

    public function test_admin_can_create_a_service(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/services', [
            'name' => 'Reiki',
            'description' => 'Energy healing session.',
            'duration_minutes' => 30,
            'price_cents' => 5000,
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Reiki')
            ->assertJsonPath('data.price', '50.00')
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('services', ['name' => 'Reiki', 'price_cents' => 5000]);
    }

    public function test_staff_cannot_create_a_service(): void
    {
        $this->actingAsStaff();

        $this->postJson('/api/services', ['name' => 'Reiki', 'duration_minutes' => 30, 'price_cents' => 5000])
            ->assertForbidden();
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidServiceProvider(): array
    {
        return [
            'missing required fields' => [[], ['name', 'duration_minutes', 'price_cents']],
            'duration not a multiple of 5' => [['name' => 'X', 'duration_minutes' => 33, 'price_cents' => 100], ['duration_minutes']],
            'duration too short' => [['name' => 'X', 'duration_minutes' => 0, 'price_cents' => 100], ['duration_minutes']],
            'duration too long' => [['name' => 'X', 'duration_minutes' => 485, 'price_cents' => 100], ['duration_minutes']],
            'negative price' => [['name' => 'X', 'duration_minutes' => 30, 'price_cents' => -1], ['price_cents']],
            'fractional price' => [['name' => 'X', 'duration_minutes' => 30, 'price_cents' => 10.5], ['price_cents']],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $errors
     */
    #[DataProvider('invalidServiceProvider')]
    public function test_create_validates_input(array $payload, array $errors): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/services', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errors);
    }

    public function test_create_rejects_a_duplicate_name(): void
    {
        $this->actingAsAdmin();
        Service::factory()->create(['name' => 'Reiki']);

        $this->postJson('/api/services', ['name' => 'Reiki', 'duration_minutes' => 30, 'price_cents' => 5000])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_admin_can_partially_update_a_service(): void
    {
        $this->actingAsAdmin();
        $service = Service::factory()->lasting(30)->create(['name' => 'Reiki']);

        $this->patchJson("/api/services/{$service->id}", ['name' => 'Reiki', 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.duration_minutes', 30);
    }

    public function test_update_validates_input(): void
    {
        $this->actingAsAdmin();
        $service = Service::factory()->create();

        $this->patchJson("/api/services/{$service->id}", ['duration_minutes' => 7])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['duration_minutes']);
    }

    public function test_staff_cannot_update_a_service(): void
    {
        $this->actingAsStaff();
        $service = Service::factory()->create();

        $this->patchJson("/api/services/{$service->id}", ['price_cents' => 1])->assertForbidden();
    }

    public function test_admin_can_delete_an_unused_service(): void
    {
        $this->actingAsAdmin();
        $service = Service::factory()->create();

        $this->deleteJson("/api/services/{$service->id}")->assertNoContent();

        $this->assertModelMissing($service);
    }

    public function test_deleting_a_service_with_appointments_returns_409(): void
    {
        $this->actingAsAdmin();
        $service = Service::factory()->create();
        Appointment::factory()->for($service)->create();

        $this->deleteJson("/api/services/{$service->id}")
            ->assertConflict()
            ->assertJsonPath('code', 'resource_in_use');
    }

    public function test_staff_cannot_delete_a_service(): void
    {
        $this->actingAsStaff();
        $service = Service::factory()->create();

        $this->deleteJson("/api/services/{$service->id}")->assertForbidden();
    }

    public function test_deleting_a_missing_service_returns_404(): void
    {
        $this->actingAsAdmin();

        $this->deleteJson('/api/services/999')->assertNotFound();
    }
}
