<?php

declare(strict_types=1);

namespace App\Listeners\Rates;

use App\Actions\Rates\ReconcileRoomTypeRatePlans;
use App\Events\Rooms\RoomTypeRateScopeChanged;

final class ReconcileRoomTypeRatePlansOnChange
{
    public function __construct(
        private ReconcileRoomTypeRatePlans $reconcile,
    ) {}

    public function handle(RoomTypeRateScopeChanged $event): void
    {
        ($this->reconcile)($event->roomType);
    }
}
