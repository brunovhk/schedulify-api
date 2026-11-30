<?php

declare(strict_types=1);

/**
 * Books one appointment from a separate PHP process, used by the concurrency
 * tests to race several real database connections against each other.
 *
 * Usage: php tests/Support/book-slot.php <start-at-unix-float> <provider> <service> <client> <starts-at-iso>
 * Prints "booked" or the domain error code (e.g. "slot_unavailable").
 */

use App\Data\NewAppointment;
use App\Exceptions\DomainException;
use App\Services\AppointmentService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $startAt, $providerId, $serviceId, $clientId, $startsAt] = $argv;

// Every process boots first, then all of them fire at the same instant.
$delay = (float) $startAt - microtime(true);

if ($delay > 0) {
    usleep((int) ($delay * 1_000_000));
}

try {
    $app->make(AppointmentService::class)->book(new NewAppointment(
        providerId: (int) $providerId,
        serviceId: (int) $serviceId,
        clientId: (int) $clientId,
        startsAt: CarbonImmutable::parse($startsAt),
    ));

    echo 'booked';
} catch (DomainException $exception) {
    echo $exception->errorCode();
}
