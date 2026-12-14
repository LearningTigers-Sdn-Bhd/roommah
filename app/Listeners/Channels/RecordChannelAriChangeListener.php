<?php

declare(strict_types=1);

namespace App\Listeners\Channels;

use App\Actions\Channels\RecordChannelAriChange;
use App\Events\Availability\InventoryChanged;
use App\Events\Rates\RatesChanged;
use App\Events\Reservations\ReservationChanged;
use App\Events\Rooms\RoomInventoryChanged;

/**
 * Turns domain rate, inventory and reservation changes into ARI outbox lines within the originating transaction.
 */
final class RecordChannelAriChangeListener
{
    public function __construct(private RecordChannelAriChange $record) {}

    public function handle(RatesChanged|InventoryChanged|ReservationChanged|RoomInventoryChanged $event): void
    {
        ($this->record)($event);
    }
}
