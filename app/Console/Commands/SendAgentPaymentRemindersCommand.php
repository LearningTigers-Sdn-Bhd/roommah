<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\CityLedger\SendAgentPaymentReminders;
use Illuminate\Console\Command;

/**
 * Emails the agents of bookings paid per booking. Runs every fifteen minutes; each email goes once.
 */
final class SendAgentPaymentRemindersCommand extends Command
{
    protected $signature = 'agent-payments:send-reminders';

    protected $description = 'Send schedule, reminder and overdue emails for bookings paid per booking';

    public function handle(SendAgentPaymentReminders $sendAgentPaymentReminders): int
    {
        $sent = $sendAgentPaymentReminders();
        $this->info("Sent {$sent} agent payment email(s).");

        return self::SUCCESS;
    }
}
