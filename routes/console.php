<?php

declare(strict_types=1);

use App\Console\Commands\DispatchChannelFullSyncs;
use App\Console\Commands\DispatchChannelRevisionPulls;
use App\Console\Commands\PruneMailEventsCommand;
use App\Console\Commands\PruneNotificationsCommand;
use App\Console\Commands\PruneSignInEventsCommand;
use App\Console\Commands\PurgeAssistantTextCommand;
use App\Console\Commands\PurgeExpiredIdentityScansCommand;
use App\Console\Commands\SendAgentPaymentRemindersCommand;
use App\Console\Commands\SendOnboardingReminders;
use Illuminate\Support\Facades\Schedule;

Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();

Schedule::command(PurgeExpiredIdentityScansCommand::class)->dailyAt('03:30')->onOneServer()->name('purge-expired-identity-scans');
Schedule::command(PurgeAssistantTextCommand::class)->dailyAt('03:35')->withoutOverlapping()->onOneServer();
Schedule::command(PruneSignInEventsCommand::class)->dailyAt('03:40')->onOneServer();
Schedule::command(PruneMailEventsCommand::class)->dailyAt('03:45')->onOneServer();
Schedule::command(PruneNotificationsCommand::class)->dailyAt('04:00')->onOneServer();

Schedule::command('night-audit:dispatch-scheduled')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command(DispatchChannelFullSyncs::class)->dailyAt('03:00')->timezone('Asia/Kuala_Lumpur')->onOneServer();
Schedule::command(DispatchChannelRevisionPulls::class)->everyFiveMinutes()->onOneServer();

Schedule::command('door-locks:maintain')->everyMinute()->withoutOverlapping()->onOneServer();

Schedule::command('booking-engine:maintain expire')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('booking-engine:maintain purge')->dailyAt('03:10')->withoutOverlapping()->onOneServer();
Schedule::command('booking-engine:maintain retry-refunds')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command(SendAgentPaymentRemindersCommand::class)->everyFifteenMinutes()->withoutOverlapping()->onOneServer();

Schedule::command(SendOnboardingReminders::class)->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('commissions:record-due')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('commissions:generate-vouchers')->monthlyOn(16, '06:00')->timezone('Asia/Kuala_Lumpur')->withoutOverlapping()->onOneServer();

Schedule::command('einvoice:refresh-status')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('webhooks:prune')->dailyAt('03:50')->withoutOverlapping()->onOneServer();
Schedule::command('einvoice:monthly-summary')->monthlyOn(1, '04:00')->timezone('Asia/Kuala_Lumpur')->withoutOverlapping()->onOneServer();
