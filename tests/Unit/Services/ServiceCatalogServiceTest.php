<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Exceptions\ResourceInUseException;
use App\Filters\ServiceFilters;
use App\Models\Appointment;
use App\Models\Provider;
use App\Models\Service;
use App\Services\ServiceCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ServiceCatalogServiceTest extends TestCase
{
    use RefreshDatabase;

    private ServiceCatalogService $catalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->catalog = new ServiceCatalogService;
    }

    public function test_paginate_orders_by_name(): void
    {
        Service::factory()->create(['name' => 'Yoga']);
        Service::factory()->create(['name' => 'Acupuncture']);

        $this->assertSame(['Acupuncture', 'Yoga'], $this->names(new ServiceFilters));
    }

    public function test_paginate_respects_page_size(): void
    {
        Service::factory()->count(3)->create();

        $page = $this->catalog->paginate(new ServiceFilters, 2);

        $this->assertCount(2, $page->items());
        $this->assertSame(3, $page->total());
    }

    public function test_paginate_filters_by_search_term_in_name_or_description(): void
    {
        Service::factory()->create(['name' => 'Sports Massage', 'description' => 'Recovery work']);
        Service::factory()->create(['name' => 'Acupuncture', 'description' => 'Needles for pain relief']);

        $this->assertSame(['Sports Massage'], $this->names(new ServiceFilters(search: 'massage')));
        $this->assertSame(['Acupuncture'], $this->names(new ServiceFilters(search: 'pain')));
    }

    public function test_paginate_filters_by_active_flag(): void
    {
        Service::factory()->create(['name' => 'Active']);
        Service::factory()->inactive()->create(['name' => 'Inactive']);

        $this->assertSame(['Active'], $this->names(new ServiceFilters(isActive: true)));
        $this->assertSame(['Inactive'], $this->names(new ServiceFilters(isActive: false)));
    }

    public function test_paginate_filters_by_provider(): void
    {
        $offered = Service::factory()->create(['name' => 'Offered']);
        Service::factory()->create(['name' => 'Not offered']);
        $provider = Provider::factory()->hasAttached($offered)->create();

        $this->assertSame(['Offered'], $this->names(new ServiceFilters(providerId: $provider->id)));
    }

    public function test_create_persists_service_and_defaults_to_active(): void
    {
        $service = $this->catalog->create(['name' => 'Reiki', 'duration_minutes' => 30, 'price_cents' => 5000]);

        $this->assertDatabaseHas('services', ['id' => $service->id, 'name' => 'Reiki']);
        $this->assertTrue($service->is_active);
    }

    public function test_update_changes_only_given_attributes(): void
    {
        $service = Service::factory()->lasting(30)->create(['price_cents' => 5000]);

        $updated = $this->catalog->update($service, ['price_cents' => 6500]);

        $this->assertSame(6500, $updated->price_cents);
        $this->assertSame(30, $updated->duration_minutes);
    }

    public function test_delete_removes_service_without_appointments(): void
    {
        $service = Service::factory()->create();
        Provider::factory()->hasAttached($service)->create();

        $this->catalog->delete($service);

        $this->assertModelMissing($service);
        $this->assertDatabaseCount('provider_service', 0);
    }

    public function test_delete_refuses_service_with_appointments(): void
    {
        $service = Service::factory()->create();
        Appointment::factory()->for($service)->create();

        $this->expectException(ResourceInUseException::class);

        try {
            $this->catalog->delete($service);
        } finally {
            $this->assertModelExists($service);
        }
    }

    /**
     * @return list<string>
     */
    private function names(ServiceFilters $filters): array
    {
        return array_values(array_map(
            static fn (Service $service): string => $service->name,
            $this->catalog->paginate($filters, 15)->items(),
        ));
    }
}
