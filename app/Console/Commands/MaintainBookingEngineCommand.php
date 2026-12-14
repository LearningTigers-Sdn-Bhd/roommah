<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\BookingEngine\ExpireBookingHolds;
use App\Actions\BookingEngine\PurgeBookingHoldGuestDetails;
use App\Actions\BookingEngine\ResendWaitingOnlineRefunds;
use Illuminate\Console\Command;

final class MaintainBookingEngineCommand extends Command
{
    protected $signature = 'booking-engine:maintain {task : expire, purge or retry-refunds}';

    protected $description = 'Expire booking holds, purge retained guest details or retry pending refunds';

    public function handle(ExpireBookingHolds $expire, PurgeBookingHoldGuestDetails $purge, ResendWaitingOnlineRefunds $retry): int
    {
        $count = match ($this->argument('task')) {
            'expire' => $expire(),
            'purge' => $purge(),
            'retry-refunds' => $retry(),
            default => null,
        };

        if ($count === null) {
            $this->error('Choose expire, purge, or retry-refunds.');

            return self::INVALID;
        }

        $this->info("Processed {$count} rows.");

        return self::SUCCESS;
    }
}
