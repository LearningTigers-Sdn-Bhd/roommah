<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Actions\CityLedger\SettleToCityLedger;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\User;
use App\Services\CityLedger\ArInvoiceResult;
use Illuminate\Support\Facades\DB;

/** Settles a company-paid event folio to the city ledger. The folio closes, so a Confirmed event completes. */
final class SettleEventToCityLedger
{
    public function __construct(private SettleToCityLedger $settle, private CompleteEvent $completeEvent) {}

    public function __invoke(User $actor, Event $event, Folio $folio): ArInvoiceResult
    {
        return DB::transaction(function () use ($actor, $event, $folio): ArInvoiceResult {
            $result = ($this->settle)($actor, $folio);

            if (! $result->isRefused()) {
                ($this->completeEvent)($actor, $event);
            }

            return $result;
        });
    }
}
