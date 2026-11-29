<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\TimeSlot;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Caches computed availability per provider, day, and service duration.
 *
 * Invalidation uses a per-provider version counter that is part of every key:
 * bumping it makes all of the provider's cached days unreachable at once,
 * without scanning keys (which Redis cannot do efficiently). Stale entries
 * simply expire with their TTL.
 */
final class AvailabilityCache
{
    private const string PREFIX = 'availability';

    public function __construct(
        private readonly Cache $cache,
        private readonly Config $config,
    ) {}

    /**
     * @param  Closure(): list<TimeSlot>  $compute
     * @return list<TimeSlot>
     */
    public function remember(int $providerId, CarbonImmutable $date, int $durationMinutes, Closure $compute): array
    {
        $key = $this->key($providerId, $date, $durationMinutes);
        $cached = $this->cache->get($key);

        if (is_array($cached)) {
            return $this->hydrate($cached);
        }

        $slots = $compute();
        $this->cache->put($key, $this->dehydrate($slots), $this->ttl());

        return $slots;
    }

    /**
     * Invalidates every cached day of the provider.
     */
    public function invalidate(int $providerId): void
    {
        $this->cache->increment($this->versionKey($providerId));
    }

    public function key(int $providerId, CarbonImmutable $date, int $durationMinutes): string
    {
        return sprintf(
            '%s:provider:%d:v%d:%s:%dmin',
            self::PREFIX,
            $providerId,
            $this->version($providerId),
            $date->toDateString(),
            $durationMinutes,
        );
    }

    private function version(int $providerId): int
    {
        $version = $this->cache->get($this->versionKey($providerId));

        return is_int($version) || is_numeric($version) ? (int) $version : 0;
    }

    private function versionKey(int $providerId): string
    {
        return sprintf('%s:provider:%d:version', self::PREFIX, $providerId);
    }

    private function ttl(): int
    {
        return $this->config->integer('scheduling.availability_cache_ttl', 600);
    }

    /**
     * @param  list<TimeSlot>  $slots
     * @return list<array{string, string}>
     */
    private function dehydrate(array $slots): array
    {
        return array_map(
            static fn (TimeSlot $slot): array => [$slot->start->toIso8601String(), $slot->end->toIso8601String()],
            $slots,
        );
    }

    /**
     * @param  array<mixed>  $payload
     * @return list<TimeSlot>
     */
    private function hydrate(array $payload): array
    {
        $slots = [];

        foreach ($payload as $entry) {
            if (is_array($entry) && is_string($entry[0] ?? null) && is_string($entry[1] ?? null)) {
                $slots[] = new TimeSlot(CarbonImmutable::parse($entry[0]), CarbonImmutable::parse($entry[1]));
            }
        }

        return $slots;
    }
}
