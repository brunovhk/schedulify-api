<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Expired API tokens are rejected immediately; this only reclaims storage.
Schedule::command('sanctum:prune-expired --hours=24')
    ->daily()
    ->withoutOverlapping()
    ->onOneServer();
