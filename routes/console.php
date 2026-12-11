<?php

declare(strict_types=1);

use App\Console\Commands\PruneMailEventsCommand;
use App\Console\Commands\PruneNotificationsCommand;
use App\Console\Commands\PruneSignInEventsCommand;
use Illuminate\Support\Facades\Schedule;

Schedule::command(PruneSignInEventsCommand::class)->dailyAt('03:40')->onOneServer();
Schedule::command(PruneMailEventsCommand::class)->dailyAt('03:45')->onOneServer();
Schedule::command(PruneNotificationsCommand::class)->dailyAt('04:00')->onOneServer();
