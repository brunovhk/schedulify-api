<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Appointment;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_numeric_attributes_are_cast_to_integers(): void
    {
        $service = Service::factory()->lasting(45)->create(['price_cents' => 9000])->refresh();

        $this->assertSame(45, $service->duration_minutes);
        $this->assertSame(9000, $service->price_cents);
        $this->assertTrue($service->is_active);
    }

    public function test_service_has_appointments(): void
    {
        $service = Service::factory()->create();
        Appointment::factory()->for($service)->count(2)->create();

        $this->assertCount(2, $service->appointments);
    }

    public function test_active_scope_excludes_inactive_services(): void
    {
        $active = Service::factory()->create();
        Service::factory()->inactive()->create();

        $this->assertSame([$active->id], Service::query()->active()->pluck('id')->all());
    }
}
