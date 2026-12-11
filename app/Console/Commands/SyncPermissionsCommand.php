<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Staff\SyncPermissions;
use Illuminate\Console\Command;

final class SyncPermissionsCommand extends Command
{
    protected $signature = 'permissions:sync';

    protected $description = 'Create missing permissions and grant newly added ones to matching default roles.';

    public function handle(SyncPermissions $syncPermissions): int
    {
        $created = $syncPermissions();

        $this->components->info(sprintf('Permissions synced (%d newly created).', $created));

        return self::SUCCESS;
    }
}
