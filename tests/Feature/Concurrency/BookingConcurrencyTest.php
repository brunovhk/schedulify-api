<?php

declare(strict_types=1);

namespace Tests\Feature\Concurrency;

use App\Data\NewAppointment;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Provider;
use App\Models\Service;
use App\Services\AppointmentService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsSchedulingFixtures;
use Tests\TestCase;

/**
 * Proves the booking lock on a real MySQL server, where row locks exist.
 *
 * Run with: DB_CONNECTION=mysql DB_DATABASE=schedulify_testing php artisan test --group=mysql
 * (or `composer test:mysql`). Skipped on SQLite, which has no row-level locks.
 */
#[Group('mysql')]
final class BookingConcurrencyTest extends TestCase
{
    use BuildsSchedulingFixtures;

    // Truncation instead of transactions: fixtures must be committed so other
    // connections and processes can see (and lock) them.
    use DatabaseTruncation {
        truncateDatabaseTables as truncateMySqlDatabaseTables;
    }

    private const string MYSQL_LOCK_WAIT_TIMEOUT = '1205';

    private Service $service;

    private Provider $provider;

    private Client $client;

    /**
     * Runs before setUp() can skip the test. On SQLite it must do nothing:
     * the truncation trait would mark the shared database as migrated without
     * keeping the in-memory connection, and every RefreshDatabase test running
     * afterwards would find no tables.
     */
    protected function truncateDatabaseTables(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->truncateMySqlDatabaseTables();
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Row-level locking requires MySQL: run with DB_CONNECTION=mysql.');
        }

        $this->service = Service::factory()->lasting(30)->create();
        $this->provider = $this->bookableProvider($this->service);
        $this->client = Client::factory()->create();
    }

    protected function tearDown(): void
    {
        DB::purge('competitor');

        // DatabaseTruncation only cleans up *before* a test. The rows committed
        // here would otherwise leak into the transactional (RefreshDatabase)
        // tests that run afterwards in random order.
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->truncateTablesForAllConnections();
        }

        parent::tearDown();
    }

    /**
     * A second, independent connection, standing in for a concurrent request.
     */
    private function competitor(): Connection
    {
        config(['database.connections.competitor' => config('database.connections.mysql')]);

        return DB::connection('competitor');
    }

    private function nextMondayAt(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse("next monday {$time}");
    }

    private function bookNextMonday(string $time, ?Provider $provider = null, ?Client $client = null): Appointment
    {
        return $this->app->make(AppointmentService::class)->book(new NewAppointment(
            providerId: ($provider ?? $this->provider)->id,
            serviceId: $this->service->id,
            clientId: ($client ?? $this->client)->id,
            startsAt: $this->nextMondayAt($time),
        ));
    }

    /**
     * The competitor takes a SHARED lock on the provider row on purpose: it
     * conflicts with the service's `SELECT ... FOR UPDATE`, but not with the
     * shared lock MySQL takes for the foreign-key check on INSERT. So this test
     * only passes if the service really locks the provider; an exclusive lock
     * here would also block the bare INSERT and hide a missing lock.
     */
    public function test_booking_waits_while_another_transaction_holds_the_provider_lock(): void
    {
        $competitor = $this->competitor();
        $competitor->beginTransaction();
        $competitor->table('providers')->where('id', $this->provider->id)->sharedLock()->first();

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            $this->bookNextMonday('10:00');
            $this->fail('The booking must block on the provider lock instead of proceeding.');
        } catch (QueryException $exception) {
            $this->assertSame(self::MYSQL_LOCK_WAIT_TIMEOUT, (string) ($exception->errorInfo[1] ?? ''));
        } finally {
            $competitor->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = DEFAULT');
        }

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_rescheduling_waits_for_the_same_provider_lock(): void
    {
        $appointment = $this->bookNextMonday('09:00');

        $competitor = $this->competitor();
        $competitor->beginTransaction();
        $competitor->table('providers')->where('id', $this->provider->id)->sharedLock()->first();

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            $this->app->make(AppointmentService::class)->reschedule($appointment, $this->nextMondayAt('14:00'));
            $this->fail('Rescheduling must block on the provider lock instead of proceeding.');
        } catch (QueryException $exception) {
            $this->assertSame(self::MYSQL_LOCK_WAIT_TIMEOUT, (string) ($exception->errorInfo[1] ?? ''));
        } finally {
            $competitor->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = DEFAULT');
        }

        $this->assertSame('09:00', $appointment->refresh()->starts_at->format('H:i'));
    }

    public function test_the_lock_is_scoped_to_one_provider(): void
    {
        $otherProvider = $this->bookableProvider($this->service);

        $competitor = $this->competitor();
        $competitor->beginTransaction();
        $competitor->table('providers')->where('id', $otherProvider->id)->sharedLock()->first();

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            $appointment = $this->bookNextMonday('10:00');
        } finally {
            $competitor->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = DEFAULT');
        }

        $this->assertSame($this->provider->id, $appointment->provider_id);
    }

    public function test_only_one_of_many_simultaneous_requests_gets_the_slot(): void
    {
        $contenders = 6;
        $startAt = sprintf('%.6F', microtime(true) + 2.0);
        $startsAt = $this->nextMondayAt('10:00')->toIso8601String();
        $clients = Client::factory()->count($contenders)->create();

        $results = Process::pool(function ($pool) use ($clients, $startAt, $startsAt): void {
            foreach ($clients as $client) {
                $pool->path(base_path())->command([
                    PHP_BINARY, 'tests/Support/book-slot.php',
                    $startAt, (string) $this->provider->id, (string) $this->service->id, (string) $client->id, $startsAt,
                ]);
            }
        })->start()->wait();

        $outcomes = [];

        foreach ($results as $result) {
            $this->assertTrue($result->successful(), $result->errorOutput());
            $outcomes[] = trim($result->output());
        }

        sort($outcomes);

        $this->assertSame(['booked', ...array_fill(0, $contenders - 1, 'slot_unavailable')], $outcomes);
        $this->assertDatabaseCount('appointments', 1);
    }
}
