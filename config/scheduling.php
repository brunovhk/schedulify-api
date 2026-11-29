<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Slot Interval
    |--------------------------------------------------------------------------
    |
    | Granularity, in minutes, of the grid on which available start times are
    | offered (e.g. 15 means 09:00, 09:15, 09:30, ...).
    |
    */

    'slot_interval_minutes' => (int) env('SCHEDULING_SLOT_INTERVAL', 15),

    /*
    |--------------------------------------------------------------------------
    | Availability Cache TTL
    |--------------------------------------------------------------------------
    |
    | How long, in seconds, computed availability is cached. Entries are also
    | invalidated eagerly whenever a provider's agenda or schedule changes.
    |
    */

    'availability_cache_ttl' => (int) env('SCHEDULING_AVAILABILITY_CACHE_TTL', 600),

    /*
    |--------------------------------------------------------------------------
    | Booking Horizon
    |--------------------------------------------------------------------------
    |
    | How many days ahead clients may look up availability.
    |
    */

    'booking_horizon_days' => (int) env('SCHEDULING_BOOKING_HORIZON_DAYS', 90),

];
