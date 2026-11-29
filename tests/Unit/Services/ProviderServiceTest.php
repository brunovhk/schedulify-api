<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Exceptions\ResourceInUseException;
use App\Filters\ProviderFilters;
use App\Models\Appointment;
use App\Models\Provider;
use App\Models\Service;
use App\Services\ProviderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProviderServiceTest extends TestCase
{
    use RefreshDatabase;

    private ProviderService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new ProviderService;
    }

    public function test_paginate_orders_by_name_and_eager_loads_services(): void
    {
        Provider::factory()->create(['name' => 'Zoe']);
        Provider::factory()->hasAttached(Service::factory())->create(['name' => 'Adam']);

        $page = $this->service->paginate(new ProviderFilters, 15);

        $this->assertSame(['Adam', 'Zoe'], collect($page->items())->pluck('name')->all());
        $this->assertTrue($page->items()[0]->relationLoaded('services'));
        $this->assertSame(2, $page->total());
    }

    public function test_paginate_respects_page_size(): void
    {
        Provider::factory()->count(3)->create();

        $page = $this->service->paginate(new ProviderFilters, 2);

        $this->assertCount(2, $page->items());
        $this->assertSame(2, $page->lastPage());
    }

    public function test_paginate_filters_by_search_term(): void
    {
        Provider::factory()->create(['name' => 'Olivia Bennett', 'specialty' => 'General Practice']);
        Provider::factory()->create(['name' => 'Marcus Reed', 'email' => 'marcus@clinic.test', 'specialty' => 'Physiotherapy']);

        $this->assertSame(['Marcus Reed'], $this->names(new ProviderFilters(search: 'physio')));
        $this->assertSame(['Marcus Reed'], $this->names(new ProviderFilters(search: 'marcus@clinic')));
        $this->assertSame(['Olivia Bennett'], $this->names(new ProviderFilters(search: 'Bennett')));
    }

    public function test_paginate_filters_by_active_flag(): void
    {
        Provider::factory()->create(['name' => 'Active']);
        Provider::factory()->inactive()->create(['name' => 'Inactive']);

        $this->assertSame(['Active'], $this->names(new ProviderFilters(isActive: true)));
        $this->assertSame(['Inactive'], $this->names(new ProviderFilters(isActive: false)));
    }

    public function test_paginate_filters_by_offered_service(): void
    {
        $massage = Service::factory()->create();
        Provider::factory()->hasAttached($massage)->create(['name' => 'Offers it']);
        Provider::factory()->create(['name' => 'Does not']);

        $this->assertSame(['Offers it'], $this->names(new ProviderFilters(serviceId: $massage->id)));
    }

    public function test_details_loads_services(): void
    {
        $provider = Provider::factory()->hasAttached(Service::factory()->count(2))->create();

        $this->assertCount(2, $this->service->details($provider->fresh() ?? $provider)->services);
    }

    public function test_create_persists_provider_and_syncs_services(): void
    {
        $services = Service::factory()->count(2)->create();

        $provider = $this->service->create(
            ['name' => 'Jane Doe', 'email' => 'jane@clinic.test', 'is_active' => true],
            array_values(array_map(static fn (Service $service): int => $service->id, $services->all())),
        );

        $this->assertDatabaseHas('providers', ['id' => $provider->id, 'email' => 'jane@clinic.test']);
        $this->assertEqualsCanonicalizing($services->modelKeys(), $provider->services->modelKeys());
    }

    public function test_create_without_service_ids_attaches_nothing_and_defaults_to_active(): void
    {
        $provider = $this->service->create(['name' => 'Jane Doe', 'email' => 'jane@clinic.test']);

        $this->assertCount(0, $provider->services);
        $this->assertTrue($provider->is_active);
    }

    public function test_update_changes_attributes_and_replaces_services(): void
    {
        [$old, $new] = Service::factory()->count(2)->create()->all();
        $provider = Provider::factory()->hasAttached($old)->create();

        $updated = $this->service->update($provider, ['name' => 'Renamed'], [$new->id]);

        $this->assertSame('Renamed', $updated->name);
        $this->assertSame([$new->id], $updated->services->modelKeys());
    }

    public function test_update_with_null_service_ids_keeps_current_services(): void
    {
        $service = Service::factory()->create();
        $provider = Provider::factory()->hasAttached($service)->create();

        $updated = $this->service->update($provider, ['name' => 'Renamed'], null);

        $this->assertSame([$service->id], $updated->services->modelKeys());
    }

    public function test_update_with_empty_service_ids_detaches_all(): void
    {
        $provider = Provider::factory()->hasAttached(Service::factory())->create();

        $this->assertCount(0, $this->service->update($provider, [], [])->services);
    }

    public function test_delete_removes_provider_without_appointments(): void
    {
        $provider = Provider::factory()->hasAttached(Service::factory())->create();

        $this->service->delete($provider);

        $this->assertModelMissing($provider);
        $this->assertDatabaseCount('provider_service', 0);
    }

    public function test_delete_refuses_provider_with_appointments(): void
    {
        $provider = Provider::factory()->create();
        Appointment::factory()->for($provider)->create();

        try {
            $this->service->delete($provider);
            $this->fail('Expected ResourceInUseException.');
        } catch (ResourceInUseException $exception) {
            $this->assertSame(409, $exception->status());
            $this->assertSame('resource_in_use', $exception->errorCode());
        }

        $this->assertModelExists($provider);
    }

    /**
     * @return list<string>
     */
    private function names(ProviderFilters $filters): array
    {
        return array_values(array_map(
            static fn (Provider $provider): string => $provider->name,
            $this->service->paginate($filters, 15)->items(),
        ));
    }
}
