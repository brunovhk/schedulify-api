<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Appointment;
use App\Models\Provider;
use App\Models\ProviderSchedule;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_provider_offers_many_services(): void
    {
        $provider = Provider::factory()->create();
        $services = Service::factory()->count(2)->create();

        $provider->services()->attach($services);

        $this->assertEqualsCanonicalizing($services->modelKeys(), $provider->services->modelKeys());
        $this->assertTrue($services->first()?->providers->contains($provider));
    }

    public function test_provider_has_schedules_and_appointments(): void
    {
        $provider = Provider::factory()->create();
        ProviderSchedule::factory()->for($provider)->onDay(1)->create();
        ProviderSchedule::factory()->for($provider)->onDay(2)->create();
        Appointment::factory()->for($provider)->create();

        $this->assertCount(2, $provider->schedules);
        $this->assertCount(1, $provider->appointments);
    }

    public function test_active_scope_excludes_inactive_providers(): void
    {
        $active = Provider::factory()->create();
        Provider::factory()->inactive()->create();

        $this->assertSame([$active->id], Provider::query()->active()->pluck('id')->all());
    }

    public function test_is_active_is_cast_to_boolean(): void
    {
        $provider = Provider::factory()->inactive()->create()->refresh();

        $this->assertFalse($provider->is_active);
    }
}
