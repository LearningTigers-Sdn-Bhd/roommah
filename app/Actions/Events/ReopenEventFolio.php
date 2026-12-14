<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Actions\Folio\FolioStatusResult;
use App\Actions\Folio\ReopenFolio;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Reopens the closed event folio, then puts a Completed event back to Confirmed. */
final class ReopenEventFolio
{
    public function __construct(private ReopenFolio $reopenFolio, private ReopenEvent $reopenEvent) {}

    public function __invoke(User $actor, Event $event, Folio $folio): FolioStatusResult
    {
        return DB::transaction(function () use ($actor, $event, $folio): FolioStatusResult {
            $result = ($this->reopenFolio)($actor, $folio);

            if ($result->isOk()) {
                ($this->reopenEvent)($actor, $event);
            }

            return $result;
        });
    }
}
