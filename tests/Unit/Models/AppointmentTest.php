<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Provider;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class AppointmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_appointment_belongs_to_provider_service_and_client(): void
    {
        $appointment = Appointment::factory()->create();

        $this->assertInstanceOf(Provider::class, $appointment->provider);
        $this->assertInstanceOf(Service::class, $appointment->service);
        $this->assertInstanceOf(Client::class, $appointment->client);
    }

    public function test_factory_derives_end_time_from_service_duration(): void
    {
        $startsAt = Carbon::parse('2030-01-07 10:00:00');
        $service = Service::factory()->lasting(45)->create();

        $appointment = Appointment::factory()->for($service)->startingAt($startsAt)->create()->refresh();

        $this->assertTrue($appointment->starts_at->equalTo($startsAt));
        $this->assertTrue($appointment->ends_at->equalTo($startsAt->copy()->addMinutes(45)));
    }

    public function test_status_is_cast_to_enum_and_defaults_to_scheduled(): void
    {
        $appointment = new Appointment;
        $this->assertSame(AppointmentStatus::Scheduled, $appointment->status);

        $confirmed = Appointment::factory()->withStatus(AppointmentStatus::Confirmed)->create()->refresh();
        $this->assertSame(AppointmentStatus::Confirmed, $confirmed->status);
    }
}
