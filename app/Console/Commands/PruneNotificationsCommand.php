<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Notifications\PruneNotifications;
use Illuminate\Console\Command;

final class PruneNotificationsCommand extends Command
{
    protected $signature = 'notifications:prune';

    protected $description = 'Delete in-app notifications older than one year';

    public function handle(PruneNotifications $prune): int
    {
        $deleted = $prune();

        $this->info("Pruned {$deleted} notification(s).");

        return self::SUCCESS;
    }
}
