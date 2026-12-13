<?php

declare(strict_types=1);

namespace App\Jobs\FrontDesk;

use App\Actions\FrontDesk\SendStayCheckOutEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class SendStayCheckOutEmailJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public int $uniqueFor = 3600;

    public function __construct(
        public readonly int $propertyId,
        public readonly int $reservationUnitId,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function uniqueId(): string
    {
        return sprintf('checkout-email:%d:%d', $this->propertyId, $this->reservationUnitId);
    }

    public function handle(SendStayCheckOutEmail $action): void
    {
        $action($this->propertyId, $this->reservationUnitId);
    }
}
