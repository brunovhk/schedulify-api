<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Provider;
use App\Models\ProviderSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ProviderScheduleApiTest extends TestCase
{
    use RefreshDatabase;

    private const array SCHEDULE_STRUCTURE = [
        'id', 'day_of_week', 'day_name', 'start_time', 'end_time', 'break_start', 'break_end',
    ];

    public function test_staff_can_view_a_providers_weekly_schedule(): void
    {
        $this->actingAsStaff();
        $provider = Provider::factory()->create();
        ProviderSchedule::factory()->for($provider)->onDay(3)->withoutBreak()->create();
        ProviderSchedule::factory()->for($provider)->onDay(1)->create();

        $this->getJson("/api/providers/{$provider->id}/schedules")
            ->assertOk()
            ->assertExactJsonStructure(['data' => ['*' => self::SCHEDULE_STRUCTURE]])
            ->assertJsonPath('data.0.day_of_week', 1)
            ->assertJsonPath('data.0.day_name', 'Monday')
            ->assertJsonPath('data.0.start_time', '09:00')
            ->assertJsonPath('data.0.break_start', '12:00')
            ->assertJsonPath('data.1.day_name', 'Wednesday')
            ->assertJsonPath('data.1.break_start', null);
    }

    public function test_guest_cannot_view_schedules(): void
    {
        $provider = Provider::factory()->create();

        $this->getJson("/api/providers/{$provider->id}/schedules")->assertUnauthorized();
    }

    public function test_viewing_schedules_of_a_missing_provider_returns_404(): void
    {
        $this->actingAsStaff();

        $this->getJson('/api/providers/999/schedules')
            ->assertNotFound()
            ->assertJsonPath('message', 'Provider not found.');
    }

    public function test_admin_can_replace_the_weekly_schedule(): void
    {
        $this->actingAsAdmin();
        $provider = Provider::factory()->create();
        ProviderSchedule::factory()->for($provider)->onDay(1)->create();

        $this->putJson("/api/providers/{$provider->id}/schedules", [
            'schedules' => [
                ['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '12:00'],
                ['day_of_week' => 2, 'start_time' => '09:00', 'end_time' => '18:00', 'break_start' => '12:30', 'break_end' => '13:30'],
            ],
        ])
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.day_name', 'Tuesday')
            ->assertJsonPath('data.0.break_end', '13:30')
            ->assertJsonPath('data.1.day_name', 'Saturday');

        $this->assertSame([2, 6], $provider->schedules()->orderBy('day_of_week')->pluck('day_of_week')->all());
    }

    public function test_admin_can_clear_the_schedule(): void
    {
        $this->actingAsAdmin();
        $provider = Provider::factory()->create();
        ProviderSchedule::factory()->for($provider)->onDay(1)->create();

        $this->putJson("/api/providers/{$provider->id}/schedules", ['schedules' => []])
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertDatabaseCount('provider_schedules', 0);
    }

    public function test_change_that_would_strand_upcoming_appointments_returns_409(): void
    {
        $this->actingAsAdmin();
        $provider = Provider::factory()->create();
        ProviderSchedule::factory()->for($provider)->onDay(1)->create();
        $nextMonday = now()->next('Monday')->setTime(10, 0);
        Appointment::factory()->for($provider)->startingAt($nextMonday)->create();

        $this->putJson("/api/providers/{$provider->id}/schedules", ['schedules' => []])
            ->assertConflict()
            ->assertJsonPath('code', 'schedule_conflict');

        $this->assertDatabaseCount('provider_schedules', 1);
    }

    public function test_staff_cannot_change_the_schedule(): void
    {
        $this->actingAsStaff();
        $provider = Provider::factory()->create();
        ProviderSchedule::factory()->for($provider)->onDay(1)->create();

        $this->putJson("/api/providers/{$provider->id}/schedules", ['schedules' => []])->assertForbidden();

        $this->assertDatabaseCount('provider_schedules', 1);
    }

    public function test_replacing_schedules_of_a_missing_provider_returns_404(): void
    {
        $this->actingAsAdmin();

        $this->putJson('/api/providers/999/schedules', ['schedules' => []])->assertNotFound();
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidScheduleProvider(): array
    {
        $day = static fn (array $overrides = []): array => [
            'day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '18:00', ...$overrides,
        ];

        return [
            'missing schedules key' => [[], ['schedules']],
            'more than seven days' => [['schedules' => array_fill(0, 8, $day())], ['schedules']],
            'weekday out of range' => [['schedules' => [$day(['day_of_week' => 8])]], ['schedules.0.day_of_week']],
            'duplicated weekday' => [['schedules' => [$day(), $day()]], ['schedules.0.day_of_week', 'schedules.1.day_of_week']],
            'malformed time' => [['schedules' => [$day(['start_time' => '9am'])]], ['schedules.0.start_time']],
            'end before start' => [['schedules' => [$day(['start_time' => '18:00', 'end_time' => '09:00'])]], ['schedules.0.end_time']],
            'end equal to start' => [['schedules' => [$day(['end_time' => '09:00'])]], ['schedules.0.end_time']],
            'break without end' => [['schedules' => [$day(['break_start' => '12:00'])]], ['schedules.0.break_end']],
            'break without start' => [['schedules' => [$day(['break_end' => '13:00'])]], ['schedules.0.break_start']],
            'break ends before it starts' => [['schedules' => [$day(['break_start' => '13:00', 'break_end' => '12:00'])]], ['schedules.0.break_end']],
            'break before working hours' => [['schedules' => [$day(['break_start' => '08:00', 'break_end' => '10:00'])]], ['schedules.0.break_start']],
            'break after working hours' => [['schedules' => [$day(['break_start' => '17:00', 'break_end' => '19:00'])]], ['schedules.0.break_end']],
            'unknown key' => [['schedules' => [$day(['timezone' => 'UTC'])]], ['schedules.0']],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $errors
     */
    #[DataProvider('invalidScheduleProvider')]
    public function test_replace_validates_input(array $payload, array $errors): void
    {
        $this->actingAsAdmin();
        $provider = Provider::factory()->create();

        $this->putJson("/api/providers/{$provider->id}/schedules", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errors);
    }
}
