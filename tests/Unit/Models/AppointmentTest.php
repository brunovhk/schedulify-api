<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Data\TimeSlot;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Provider;
use App\Models\Service;
use Carbon\CarbonImmutable;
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

    public function test_blocking_slot_scope_keeps_only_scheduled_and_confirmed(): void
    {
        foreach (AppointmentStatus::cases() as $status) {
            Appointment::factory()->withStatus($status)->create();
        }

        $statuses = Appointment::query()->blockingSlot()->get()->map(
            static fn (Appointment $appointment): AppointmentStatus => $appointment->status,
        )->all();

        $this->assertEqualsCanonicalizing([AppointmentStatus::Scheduled, AppointmentStatus::Confirmed], $statuses);
    }

    public function test_overlapping_scope_uses_half_open_intervals(): void
    {
        $service = Service::factory()->lasting(30)->create();
        foreach (['09:00', '09:30', '10:00'] as $time) {
            Appointment::factory()->for($service)->startingAt(Carbon::parse("2030-01-07 {$time}"))->create();
        }

        $window = TimeSlot::startingAt(CarbonImmutable::parse('2030-01-07 09:30'), 30);

        $this->assertSame(
            ['09:30'],
            Appointment::query()->overlapping($window)->get()->map(
                static fn (Appointment $appointment): string => $appointment->starts_at->format('H:i'),
            )->all(),
        );
    }

    public function test_time_slot_mirrors_start_and_end(): void
    {
        $appointment = Appointment::factory()
            ->for(Service::factory()->lasting(45)->create())
            ->startingAt(Carbon::parse('2030-01-07 10:00'))
            ->create();

        $slot = $appointment->timeSlot();

        $this->assertSame('10:00', $slot->start->format('H:i'));
        $this->assertSame(45, $slot->durationInMinutes());
    }
}
