<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Guests\PurgeExpiredIdentityScans;
use Illuminate\Console\Command;

final class PurgeExpiredIdentityScansCommand extends Command
{
    protected $signature = 'guests:purge-expired-identity-scans';

    protected $description = 'Delete expired guest identity scan files according to each property retention policy';

    public function handle(PurgeExpiredIdentityScans $purge): int
    {
        $deleted = $purge();

        $this->info("Purged {$deleted} expired identity scan(s).");

        return self::SUCCESS;
    }
}
