<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Accounts\PruneSignInEvents;
use Illuminate\Console\Command;

final class PruneSignInEventsCommand extends Command
{
    protected $signature = 'accounts:prune-sign-in-events';

    protected $description = 'Delete sign-in log entries older than the 90-day retention period';

    public function handle(PruneSignInEvents $prune): int
    {
        $deleted = $prune();

        $this->info("Pruned {$deleted} sign-in event(s).");

        return self::SUCCESS;
    }
}
