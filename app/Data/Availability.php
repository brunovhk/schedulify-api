<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Provider;
use App\Models\Service;
use Carbon\CarbonImmutable;

final readonly class Availability
{
    /**
     * @param  list<TimeSlot>  $slots
     */
    public function __construct(
        public Provider $provider,
        public Service $service,
        public CarbonImmutable $date,
        public array $slots,
    ) {}
}
