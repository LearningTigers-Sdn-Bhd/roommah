<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Actions\Folio\FolioStatusResult;
use App\Actions\Reservations\CloseFolio;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Closes the event folio at a zero balance with a fresh invoice number, then completes a Confirmed event. */
final class CloseEventFolio
{
    public function __construct(private CloseFolio $closeFolio, private CompleteEvent $completeEvent) {}

    public function __invoke(User $actor, Property $property, Event $event, Folio $folio): FolioStatusResult
    {
        return DB::transaction(function () use ($actor, $property, $event, $folio): FolioStatusResult {
            $result = ($this->closeFolio)($actor, $property, null, $folio);

            if ($result->isOk()) {
                ($this->completeEvent)($actor, $event);
            }

            return $result;
        });
    }
}
