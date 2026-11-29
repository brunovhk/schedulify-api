<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Provider;
use App\Models\ProviderSchedule;
use App\Models\User;
use Database\Seeders\ClientSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed inside the test transaction; `$seed = true` would seed during the
        // initial migration and leak the demo dataset into every other test.
        $this->seed();
    }

    public function test_seeds_documented_demo_accounts(): void
    {
        $admin = User::query()->where('email', DemoUserSeeder::ADMIN_EMAIL)->firstOrFail();
        $staff = User::query()->where('email', DemoUserSeeder::STAFF_EMAIL)->firstOrFail();

        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertSame(UserRole::Staff, $staff->role);
        $this->assertTrue(Hash::check(DemoUserSeeder::PASSWORD, $admin->password));
        $this->assertTrue(Hash::check(DemoUserSeeder::PASSWORD, $staff->password));
    }

    public function test_seeds_a_complete_catalog(): void
    {
        $this->assertDatabaseCount('providers', 5);
        $this->assertDatabaseCount('services', 7);
        $this->assertDatabaseCount('clients', ClientSeeder::COUNT);
        $this->assertGreaterThan(0, Appointment::query()->count());
        $this->assertTrue(Provider::query()->where('is_active', false)->exists());
    }

    public function test_seeded_appointments_never_overlap_for_the_same_provider(): void
    {
        $appointments = Appointment::query()->orderBy('provider_id')->orderBy('starts_at')->get();

        foreach ($appointments->groupBy('provider_id') as $agenda) {
            $previous = null;

            foreach ($agenda as $appointment) {
                if ($previous instanceof Appointment) {
                    $this->assertTrue(
                        $appointment->starts_at->gte($previous->ends_at),
                        "Appointment #{$appointment->id} overlaps #{$previous->id}.",
                    );
                }

                $previous = $appointment;
            }
        }
    }

    public function test_seeded_appointments_respect_working_hours_and_breaks(): void
    {
        $schedules = ProviderSchedule::query()->get()->groupBy('provider_id');

        foreach (Appointment::query()->get() as $appointment) {
            $schedule = $schedules->get($appointment->provider_id)
                ?->firstWhere('day_of_week', $appointment->starts_at->dayOfWeekIso);

            $this->assertInstanceOf(ProviderSchedule::class, $schedule, "Appointment #{$appointment->id} is on a day off.");

            $start = $appointment->starts_at->format('H:i:s');
            $end = $appointment->ends_at->format('H:i:s');

            $this->assertGreaterThanOrEqual($schedule->start_time, $start);
            $this->assertLessThanOrEqual($schedule->end_time, $end);

            if ($schedule->hasBreak()) {
                $this->assertFalse(
                    $start < $schedule->break_end && $end > $schedule->break_start,
                    "Appointment #{$appointment->id} overlaps the provider's break.",
                );
            }
        }
    }

    public function test_upcoming_appointments_only_use_active_providers_and_services(): void
    {
        $invalid = Appointment::query()
            ->where('starts_at', '>', Carbon::now())
            ->where(function (Builder $query): void {
                $query->whereHas('provider', fn (Builder $q): Builder => $q->where('is_active', false))
                    ->orWhereHas('service', fn (Builder $q): Builder => $q->where('is_active', false));
            })
            ->count();

        $this->assertSame(0, $invalid);
    }
}
