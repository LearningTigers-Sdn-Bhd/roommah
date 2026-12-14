<?php

declare(strict_types=1);

namespace App\Jobs\DoorLocks;

use App\Actions\DoorLocks\SyncStayPasscodes;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SyncStayPasscodesJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 420;

    public int $uniqueFor = 460;

    public function __construct(
        public readonly int $propertyId,
        public readonly int $reservationUnitId,
        public readonly bool $force = false,
        public readonly bool $maintenance = false,
    ) {
        $this->onConnection((string) config('ttlock.queue_connection', 'door-locks'))->onQueue('door-locks')->afterCommit();
    }

    public function uniqueId(): string
    {
        return "{$this->propertyId}:{$this->reservationUnitId}:".($this->force ? 'force' : ($this->maintenance ? 'maintenance' : 'change'));
    }

    public function handle(SyncStayPasscodes $sync): void
    {
        if ($sync($this->propertyId, $this->reservationUnitId, $this->force, $this->maintenance) && $this->attempts() < $this->tries) {
            $this->release([30, 120, 300, 600][max(0, $this->attempts() - 1)]);
        }
    }
}
