<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Without snapshots, Horizon's metrics stay empty.
Schedule::command('horizon:snapshot')->everyFiveMinutes();
