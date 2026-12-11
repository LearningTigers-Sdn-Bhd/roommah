<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Notifications\PruneMailEvents;
use Illuminate\Console\Command;

final class PruneMailEventsCommand extends Command
{
    protected $signature = 'notifications:prune-mail-events';

    protected $description = 'Delete mail log entries older than 90 days';

    public function handle(PruneMailEvents $prune): int
    {
        $deleted = $prune();

        $this->info("Pruned {$deleted} mail event(s).");

        return self::SUCCESS;
    }
}
