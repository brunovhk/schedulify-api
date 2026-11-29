<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Provider;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsSchedulingFixtures;
use Tests\TestCase;

final class AvailabilityApiTest extends TestCase
{
    use BuildsSchedulingFixtures;
    use RefreshDatabase;

    private Service $service;

    private Provider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pinNow();
        $this->service = Service::factory()->lasting(30)->create();
        $this->provider = $this->bookableProvider($this->service);
    }

    private function uri(string $query): string
    {
        return "/api/providers/{$this->provider->id}/availability?{$query}";
    }

    public function test_returns_available_slots_for_the_day(): void
    {
        $this->actingAsStaff();
        $this->existingAppointment($this->provider, '09:00', 30);

        $response = $this->getJson($this->uri('date='.self::MONDAY."&service_id={$this->service->id}"))
            ->assertOk()
            ->assertExactJsonStructure([
                'data' => [
                    'provider_id', 'service_id', 'date', 'duration_minutes',
                    'slots' => ['*' => ['starts_at', 'ends_at']],
                ],
            ])
            ->assertJsonPath('data.provider_id', $this->provider->id)
            ->assertJsonPath('data.service_id', $this->service->id)
            ->assertJsonPath('data.date', self::MONDAY)
            ->assertJsonPath('data.duration_minutes', 30)
            ->assertJsonPath('data.slots.0.starts_at', '2030-01-07T09:30:00+00:00')
            ->assertJsonPath('data.slots.0.ends_at', '2030-01-07T10:00:00+00:00');

        $this->assertCount(10, $response->json('data.slots'));
    }

    public function test_returns_an_empty_list_on_a_day_off(): void
    {
        $this->actingAsStaff();

        $this->getJson($this->uri('date='.self::TUESDAY."&service_id={$this->service->id}"))
            ->assertOk()
            ->assertJsonPath('data.slots', []);
    }

    public function test_guest_cannot_check_availability(): void
    {
        $this->getJson($this->uri('date='.self::MONDAY."&service_id={$this->service->id}"))->assertUnauthorized();
    }

    public function test_unknown_provider_returns_404(): void
    {
        $this->actingAsStaff();

        $this->getJson('/api/providers/999/availability?date='.self::MONDAY."&service_id={$this->service->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Provider not found.');
    }

    public function test_inactive_provider_returns_422(): void
    {
        $this->actingAsStaff();
        $this->provider->update(['is_active' => false]);

        $this->getJson($this->uri('date='.self::MONDAY."&service_id={$this->service->id}"))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'provider_inactive');
    }

    public function test_inactive_service_returns_422(): void
    {
        $this->actingAsStaff();
        $this->service->update(['is_active' => false]);

        $this->getJson($this->uri('date='.self::MONDAY."&service_id={$this->service->id}"))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'service_inactive');
    }

    public function test_service_not_offered_returns_422(): void
    {
        $this->actingAsStaff();
        $other = Service::factory()->create();

        $this->getJson($this->uri('date='.self::MONDAY."&service_id={$other->id}"))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'service_not_offered');
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function invalidQueryProvider(): array
    {
        return [
            'missing parameters' => ['', ['date', 'service_id']],
            'malformed date' => ['date=07/01/2030&service_id=1', ['date']],
            'date in the past' => ['date=2030-01-05&service_id=1', ['date']],
            'date beyond the booking horizon' => ['date=2030-06-01&service_id=1', ['date']],
            'unknown service' => ['date=2030-01-07&service_id=999', ['service_id']],
        ];
    }

    /**
     * @param  list<string>  $errors
     */
    #[DataProvider('invalidQueryProvider')]
    public function test_validates_query_parameters(string $query, array $errors): void
    {
        $this->actingAsStaff();

        $this->getJson($this->uri($query))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errors);
    }
}
