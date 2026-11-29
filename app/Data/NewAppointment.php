<?php

declare(strict_types=1);

namespace App\Data;

use Carbon\CarbonImmutable;

final readonly class NewAppointment
{
    public function __construct(
        public int $providerId,
        public int $serviceId,
        public int $clientId,
        public CarbonImmutable $startsAt,
        public ?string $notes = null,
    ) {}
}
