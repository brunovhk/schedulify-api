<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Provider;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsSchedulingFixtures;
use Tests\TestCase;

final class AppointmentApiTest extends TestCase
{
    use BuildsSchedulingFixtures;
    use RefreshDatabase;

    private const array APPOINTMENT_STRUCTURE = [
        'id', 'status', 'status_label', 'starts_at', 'ends_at', 'duration_minutes', 'notes',
        'provider' => ['id', 'name', 'email', 'phone', 'specialty', 'is_active', 'created_at', 'updated_at'],
        'service' => ['id', 'name', 'description', 'duration_minutes', 'price_cents', 'price', 'is_active', 'created_at', 'updated_at'],
        'client' => ['id', 'name', 'email', 'phone', 'notes', 'created_at', 'updated_at'],
        'created_at', 'updated_at',
    ];

    private Service $service;

    private Provider $provider;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pinNow();
        $this->service = Service::factory()->lasting(30)->create();
        $this->provider = $this->bookableProvider($this->service);
        $this->client = Client::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'provider_id' => $this->provider->id,
            'service_id' => $this->service->id,
            'client_id' => $this->client->id,
            'starts_at' => '2030-01-07T10:00:00+00:00',
            'notes' => 'First visit.',
            ...$overrides,
        ];
    }

    // ----- POST /api/appointments -------------------------------------------

    public function test_staff_can_book_an_appointment(): void
    {
        $this->actingAsStaff();

        $this->postJson('/api/appointments', $this->payload())
            ->assertCreated()
            ->assertExactJsonStructure(['data' => self::APPOINTMENT_STRUCTURE])
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.status_label', 'Scheduled')
            ->assertJsonPath('data.starts_at', '2030-01-07T10:00:00+00:00')
            ->assertJsonPath('data.ends_at', '2030-01-07T10:30:00+00:00')
            ->assertJsonPath('data.duration_minutes', 30)
            ->assertJsonPath('data.provider.id', $this->provider->id)
            ->assertJsonPath('data.client.id', $this->client->id)
            ->assertJsonPath('data.notes', 'First visit.');

        $this->assertDatabaseHas('appointments', ['provider_id' => $this->provider->id, 'status' => 'scheduled']);
    }

    public function test_start_time_with_a_utc_offset_is_normalized(): void
    {
        $this->actingAsStaff();

        $this->postJson('/api/appointments', $this->payload(['starts_at' => '2030-01-07T07:00:00-03:00']))
            ->assertCreated()
            ->assertJsonPath('data.starts_at', '2030-01-07T10:00:00+00:00');
    }

    public function test_booked_slot_disappears_from_availability(): void
    {
        $this->actingAsStaff();
        $uri = "/api/providers/{$this->provider->id}/availability?date=".self::MONDAY."&service_id={$this->service->id}";
        $this->getJson($uri)->assertJsonPath('data.slots.0.starts_at', '2030-01-07T09:00:00+00:00');

        $this->postJson('/api/appointments', $this->payload(['starts_at' => '2030-01-07T09:00:00Z']))->assertCreated();

        $this->getJson($uri)->assertJsonPath('data.slots.0.starts_at', '2030-01-07T09:30:00+00:00');
    }

    public function test_double_booking_returns_409(): void
    {
        $this->actingAsStaff();
        $this->postJson('/api/appointments', $this->payload())->assertCreated();

        $this->postJson('/api/appointments', $this->payload([
            'client_id' => Client::factory()->create()->id,
            'starts_at' => '2030-01-07T10:15:00Z',
        ]))
            ->assertConflict()
            ->assertExactJson([
                'message' => 'The provider already has an appointment at the requested time.',
                'code' => 'slot_unavailable',
            ]);

        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_client_overlap_returns_409(): void
    {
        $this->actingAsStaff();
        $otherProvider = $this->bookableProvider($this->service);
        $this->postJson('/api/appointments', $this->payload(['provider_id' => $otherProvider->id]))->assertCreated();

        $this->postJson('/api/appointments', $this->payload())
            ->assertConflict()
            ->assertJsonPath('code', 'client_unavailable');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function businessRuleViolationProvider(): array
    {
        return [
            'in the past' => [['starts_at' => '2030-01-06T09:00:00Z'], 'appointment_in_past'],
            'before opening' => [['starts_at' => '2030-01-07T08:30:00Z'], 'outside_working_hours'],
            'during the break' => [['starts_at' => '2030-01-07T11:00:00Z'], 'outside_working_hours'],
            'day off' => [['starts_at' => '2030-01-08T10:00:00Z'], 'outside_working_hours'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('businessRuleViolationProvider')]
    public function test_business_rule_violations_return_422(array $overrides, string $code): void
    {
        $this->actingAsStaff();

        $this->postJson('/api/appointments', $this->payload($overrides))
            ->assertUnprocessable()
            ->assertJsonPath('code', $code);

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_inactive_provider_returns_422(): void
    {
        $this->actingAsStaff();
        $this->provider->update(['is_active' => false]);

        $this->postJson('/api/appointments', $this->payload())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'provider_inactive');
    }

    public function test_inactive_service_returns_422(): void
    {
        $this->actingAsStaff();
        $this->service->update(['is_active' => false]);

        $this->postJson('/api/appointments', $this->payload())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'service_inactive');
    }

    public function test_service_not_offered_returns_422(): void
    {
        $this->actingAsStaff();

        $this->postJson('/api/appointments', $this->payload(['service_id' => Service::factory()->create()->id]))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'service_not_offered');
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidPayloadProvider(): array
    {
        return [
            'unknown references' => [['provider_id' => 999, 'service_id' => 999, 'client_id' => 999], ['provider_id', 'service_id', 'client_id']],
            'malformed start' => [['starts_at' => 'next monday-ish'], ['starts_at']],
            'missing start' => [['starts_at' => null], ['starts_at']],
            'oversized notes' => [['notes' => str_repeat('a', 2001)], ['notes']],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  list<string>  $errors
     */
    #[DataProvider('invalidPayloadProvider')]
    public function test_validates_the_payload(array $overrides, array $errors): void
    {
        $this->actingAsStaff();

        $this->postJson('/api/appointments', $this->payload($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errors);
    }

    public function test_guest_cannot_book(): void
    {
        $this->postJson('/api/appointments', $this->payload())->assertUnauthorized();
    }

    // ----- GET /api/appointments --------------------------------------------

    public function test_lists_appointments_chronologically_with_pagination(): void
    {
        $this->actingAsStaff();
        $this->existingAppointment($this->provider, '12:00', 30);
        $this->existingAppointment($this->provider, '09:00', 30);
        $this->existingAppointment($this->provider, '10:00', 30);

        $this->getJson('/api/appointments?per_page=2')
            ->assertOk()
            ->assertJsonStructure(['data' => ['*' => self::APPOINTMENT_STRUCTURE], 'links', 'meta'])
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.starts_at', '2030-01-07T09:00:00+00:00')
            ->assertJsonPath('data.1.starts_at', '2030-01-07T10:00:00+00:00');
    }

    public function test_filters_by_date_provider_client_and_status(): void
    {
        $this->actingAsStaff();
        $target = $this->existingAppointment($this->provider, '09:00', 30, AppointmentStatus::Confirmed, $this->client);
        $this->existingAppointment($this->provider, '10:00', 30, AppointmentStatus::Scheduled, $this->client);
        $this->existingAppointment(Provider::factory()->create(), '09:00', 30, AppointmentStatus::Confirmed, $this->client);
        $this->existingAppointment($this->provider, '11:30', 30, AppointmentStatus::Confirmed);

        $query = http_build_query([
            'date' => self::MONDAY,
            'provider_id' => $this->provider->id,
            'client_id' => $this->client->id,
            'status' => 'confirmed',
        ]);

        $this->getJson("/api/appointments?{$query}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $target->id);
    }

    public function test_rejects_invalid_filters(): void
    {
        $this->actingAsStaff();

        $this->getJson('/api/appointments?status=archived&date=tomorrow&provider_id=x')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'date', 'provider_id']);
    }

    public function test_guest_cannot_list_appointments(): void
    {
        $this->getJson('/api/appointments')->assertUnauthorized();
    }

    // ----- GET /api/appointments/{id} ---------------------------------------

    public function test_shows_an_appointment(): void
    {
        $this->actingAsStaff();
        $appointment = $this->existingAppointment($this->provider, '09:00', 30);

        $this->getJson("/api/appointments/{$appointment->id}")
            ->assertOk()
            ->assertExactJsonStructure(['data' => self::APPOINTMENT_STRUCTURE])
            ->assertJsonPath('data.id', $appointment->id);
    }

    public function test_missing_appointment_returns_404(): void
    {
        $this->actingAsStaff();

        $this->getJson('/api/appointments/999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Appointment not found.', 'code' => 'not_found']);
    }

    // ----- PATCH /api/appointments/{id}/status ------------------------------

    public function test_staff_can_confirm_an_appointment(): void
    {
        $this->actingAsStaff();
        $appointment = $this->existingAppointment($this->provider, '09:00', 30);

        $this->patchJson("/api/appointments/{$appointment->id}/status", ['status' => 'confirmed'])
            ->assertOk()
            ->assertExactJsonStructure(['data' => self::APPOINTMENT_STRUCTURE])
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.status_label', 'Confirmed');
    }

    public function test_staff_can_cancel_and_the_slot_becomes_available_again(): void
    {
        $this->actingAsStaff();
        $appointment = $this->existingAppointment($this->provider, '09:00', 30, AppointmentStatus::Confirmed);
        $uri = "/api/providers/{$this->provider->id}/availability?date=".self::MONDAY."&service_id={$this->service->id}";
        $this->getJson($uri)->assertJsonPath('data.slots.0.starts_at', '2030-01-07T09:30:00+00:00');

        $this->patchJson("/api/appointments/{$appointment->id}/status", ['status' => 'cancelled'])->assertOk();

        $this->getJson($uri)->assertJsonPath('data.slots.0.starts_at', '2030-01-07T09:00:00+00:00');
    }

    public function test_staff_can_complete_an_appointment_after_it_started(): void
    {
        $this->actingAsStaff();
        $appointment = $this->existingAppointment($this->provider, '09:00', 30, AppointmentStatus::Confirmed);
        $this->pinNow(self::MONDAY.' 09:30:00');

        $this->patchJson("/api/appointments/{$appointment->id}/status", ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_invalid_transition_returns_422(): void
    {
        $this->actingAsStaff();
        $appointment = $this->existingAppointment($this->provider, '09:00', 30);

        $this->patchJson("/api/appointments/{$appointment->id}/status", ['status' => 'completed'])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'An appointment cannot move from "scheduled" to "completed".',
                'code' => 'invalid_status_transition',
            ]);
    }

    public function test_outcome_before_start_returns_422(): void
    {
        $this->actingAsAdmin();
        $appointment = $this->existingAppointment($this->provider, '09:00', 30, AppointmentStatus::Confirmed);

        $this->patchJson("/api/appointments/{$appointment->id}/status", ['status' => 'no_show'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_status_transition');
    }

    public function test_only_admins_can_mark_a_no_show(): void
    {
        $appointment = $this->existingAppointment($this->provider, '09:00', 30, AppointmentStatus::Confirmed);
        $this->pinNow(self::MONDAY.' 09:30:00');

        $this->actingAsStaff();
        $this->patchJson("/api/appointments/{$appointment->id}/status", ['status' => 'no_show'])->assertForbidden();
        $this->assertSame(AppointmentStatus::Confirmed, $appointment->refresh()->status);

        $this->actingAsAdmin();
        $this->patchJson("/api/appointments/{$appointment->id}/status", ['status' => 'no_show'])
            ->assertOk()
            ->assertJsonPath('data.status', 'no_show');
    }

    public function test_status_must_be_a_known_value(): void
    {
        $this->actingAsStaff();
        $appointment = $this->existingAppointment($this->provider, '09:00', 30);

        $this->patchJson("/api/appointments/{$appointment->id}/status", ['status' => 'archived'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->patchJson("/api/appointments/{$appointment->id}/status", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_updating_a_missing_appointment_returns_404(): void
    {
        $this->actingAsStaff();

        $this->patchJson('/api/appointments/999/status', ['status' => 'confirmed'])->assertNotFound();
    }

    // ----- PATCH /api/appointments/{id}/reschedule --------------------------

    public function test_staff_can_reschedule_an_appointment(): void
    {
        $this->actingAsStaff();
        $appointment = $this->existingAppointment($this->provider, '09:00', 30, AppointmentStatus::Confirmed, $this->client, $this->service);

        $this->patchJson("/api/appointments/{$appointment->id}/reschedule", ['starts_at' => '2030-01-07T09:00:00-03:00'])
            ->assertOk()
            ->assertExactJsonStructure(['data' => self::APPOINTMENT_STRUCTURE])
            ->assertJsonPath('data.id', $appointment->id)
            ->assertJsonPath('data.starts_at', '2030-01-07T12:00:00+00:00')
            ->assertJsonPath('data.ends_at', '2030-01-07T12:30:00+00:00')
            ->assertJsonPath('data.status', 'scheduled');
    }

    public function test_rescheduling_moves_the_slot_in_availability(): void
    {
        $this->actingAsStaff();
        $appointment = $this->existingAppointment($this->provider, '09:00', 30, client: $this->client, service: $this->service);
        $uri = "/api/providers/{$this->provider->id}/availability?date=".self::MONDAY."&service_id={$this->service->id}";
        $this->getJson($uri)->assertJsonPath('data.slots.0.starts_at', '2030-01-07T09:30:00+00:00');

        $this->patchJson("/api/appointments/{$appointment->id}/reschedule", ['starts_at' => '2030-01-07T12:30:00Z'])->assertOk();

        $starts = array_column($this->getJson($uri)->json('data.slots'), 'starts_at');
        $this->assertSame('2030-01-07T09:00:00+00:00', $starts[0]);
        $this->assertNotContains('2030-01-07T12:30:00+00:00', $starts);
    }

    public function test_rescheduling_onto_a_booked_slot_returns_409(): void
    {
        $this->actingAsStaff();
        $appointment = $this->existingAppointment($this->provider, '09:00', 30, client: $this->client, service: $this->service);
        $this->existingAppointment($this->provider, '10:00', 30);

        $this->patchJson("/api/appointments/{$appointment->id}/reschedule", ['starts_at' => '2030-01-07T10:00:00Z'])
            ->assertConflict()
            ->assertJsonPath('code', 'slot_unavailable');
    }

    public function test_rescheduling_outside_working_hours_returns_422(): void
    {
        $this->actingAsStaff();
        $appointment = $this->existingAppointment($this->provider, '09:00', 30, client: $this->client, service: $this->service);

        $this->patchJson("/api/appointments/{$appointment->id}/reschedule", ['starts_at' => '2030-01-07T11:00:00Z'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'outside_working_hours');
    }

    public function test_finished_appointments_cannot_be_rescheduled(): void
    {
        $this->actingAsStaff();
        $appointment = $this->existingAppointment($this->provider, '09:00', 30, AppointmentStatus::Cancelled, $this->client);

        $this->patchJson("/api/appointments/{$appointment->id}/reschedule", ['starts_at' => '2030-01-07T10:00:00Z'])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'A "cancelled" appointment cannot be rescheduled. Only scheduled or confirmed appointments can.',
                'code' => 'appointment_not_reschedulable',
            ]);
    }

    public function test_reschedule_validates_the_payload(): void
    {
        $this->actingAsStaff();
        $appointment = $this->existingAppointment($this->provider, '09:00', 30);

        $this->patchJson("/api/appointments/{$appointment->id}/reschedule", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['starts_at']);

        $this->patchJson("/api/appointments/{$appointment->id}/reschedule", ['starts_at' => 'later today'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['starts_at']);
    }

    public function test_rescheduling_a_missing_appointment_returns_404(): void
    {
        $this->actingAsStaff();

        $this->patchJson('/api/appointments/999/reschedule', ['starts_at' => '2030-01-07T10:00:00Z'])
            ->assertNotFound()
            ->assertJsonPath('message', 'Appointment not found.');
    }

    public function test_guest_cannot_reschedule(): void
    {
        $appointment = Appointment::factory()->create();

        $this->patchJson("/api/appointments/{$appointment->id}/reschedule", ['starts_at' => '2030-01-07T10:00:00Z'])
            ->assertUnauthorized();
    }

    public function test_guest_cannot_update_status(): void
    {
        $appointment = Appointment::factory()->create();

        $this->patchJson("/api/appointments/{$appointment->id}/status", ['status' => 'confirmed'])->assertUnauthorized();
    }
}
