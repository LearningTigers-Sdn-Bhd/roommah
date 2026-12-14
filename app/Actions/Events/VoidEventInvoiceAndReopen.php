<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Actions\CityLedger\VoidInvoiceAndReopenFolio;
use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArInvoice;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\User;
use App\Services\CityLedger\ArInvoiceResult;
use Illuminate\Support\Facades\DB;

/** Voids the live city ledger invoice of the event folio and reopens the folio; a Completed event is Confirmed again. */
final class VoidEventInvoiceAndReopen
{
    public function __construct(private VoidInvoiceAndReopenFolio $voidAndReopen, private ReopenEvent $reopenEvent) {}

    public function __invoke(User $actor, Event $event, Folio $folio): ArInvoiceResult
    {
        return DB::transaction(function () use ($actor, $event, $folio): ArInvoiceResult {
            $invoice = ArInvoice::query()
                ->where('property_id', $folio->property_id)
                ->where('folio_id', $folio->id)
                ->where('type', ArInvoiceType::Invoice->value)
                ->where('status', '<>', ArInvoiceStatus::Void->value)
                ->orderByDesc('id')
                ->first();

            if ($invoice === null) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_NOT_AN_OPEN_INVOICE);
            }

            $result = ($this->voidAndReopen)($actor, $invoice);

            if (! $result->isRefused()) {
                ($this->reopenEvent)($actor, $event);
            }

            return $result;
        });
    }
}
