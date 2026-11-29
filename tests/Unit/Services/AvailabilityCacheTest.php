<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Data\TimeSlot;
use App\Services\AvailabilityCache;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class AvailabilityCacheTest extends TestCase
{
    private AvailabilityCache $cache;

    private CarbonImmutable $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cache = $this->app->make(AvailabilityCache::class);
        $this->date = CarbonImmutable::parse('2030-01-07');
    }

    /**
     * @return list<TimeSlot>
     */
    private function slots(): array
    {
        return [
            TimeSlot::startingAt(CarbonImmutable::parse('2030-01-07 09:00'), 30),
            TimeSlot::startingAt(CarbonImmutable::parse('2030-01-07 09:15'), 30),
        ];
    }

    public function test_remember_computes_once_and_serves_equivalent_slots_afterwards(): void
    {
        $calls = 0;
        $compute = function () use (&$calls): array {
            $calls++;

            return $this->slots();
        };

        $first = $this->cache->remember(1, $this->date, 30, $compute);
        $second = $this->cache->remember(1, $this->date, 30, $compute);

        $this->assertSame(1, $calls);
        $this->assertCount(2, $second);
        $this->assertTrue($second[0]->start->equalTo($first[0]->start));
        $this->assertTrue($second[1]->end->equalTo($first[1]->end));
    }

    public function test_entries_are_keyed_by_provider_date_and_duration(): void
    {
        $calls = 0;
        $compute = function () use (&$calls): array {
            $calls++;

            return [];
        };

        $this->cache->remember(1, $this->date, 30, $compute);
        $this->cache->remember(1, $this->date, 60, $compute);
        $this->cache->remember(1, $this->date->addDay(), 30, $compute);
        $this->cache->remember(2, $this->date, 30, $compute);

        $this->assertSame(4, $calls);
    }

    public function test_invalidate_forces_recomputation_for_that_provider_only(): void
    {
        $calls = [1 => 0, 2 => 0];

        foreach ([1, 2] as $provider) {
            $this->cache->remember($provider, $this->date, 30, function () use (&$calls, $provider): array {
                $calls[$provider]++;

                return [];
            });
        }

        $this->cache->invalidate(1);

        foreach ([1, 2] as $provider) {
            $this->cache->remember($provider, $this->date, 30, function () use (&$calls, $provider): array {
                $calls[$provider]++;

                return [];
            });
        }

        $this->assertSame([1 => 2, 2 => 1], $calls);
    }

    public function test_key_embeds_the_provider_version(): void
    {
        $this->assertSame('availability:provider:7:v0:2030-01-07:45min', $this->cache->key(7, $this->date, 45));

        $this->cache->invalidate(7);
        $this->cache->invalidate(7);

        $this->assertSame('availability:provider:7:v2:2030-01-07:45min', $this->cache->key(7, $this->date, 45));
    }

    public function test_corrupted_entries_are_ignored(): void
    {
        Cache::put($this->cache->key(1, $this->date, 30), [['not-a-date'], 'garbage', [null, null]]);

        $this->assertSame([], $this->cache->remember(1, $this->date, 30, fn (): array => $this->slots()));
    }

    public function test_non_array_payload_triggers_recomputation(): void
    {
        Cache::put($this->cache->key(1, $this->date, 30), 'corrupted');

        $this->assertCount(2, $this->cache->remember(1, $this->date, 30, fn (): array => $this->slots()));
    }
}
