<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Folio\FolioStatusResult;
use App\Enums\BusinessDates\DocumentType;
use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioInvoiceIssue;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\BusinessDates\NextDocumentNumber;
use App\Services\Folio\FolioBalance;
use App\Services\Payments\OnlineRefundLedger;
use App\Services\Reservations\FolioCloseGuard;
use Illuminate\Support\Facades\DB;

/**
 * Closes an Open folio with a zero balance, no applicable in-house units, and no incoming scheduled charges.
 * Always issues a fresh invoice number transactionally and appends a FolioInvoiceIssue record so reopened
 * folios get a new number on reclose while preserving every prior issue record.
 */
final class CloseFolio
{
    public function __construct(
        private FolioBalance $folioBalance,
        private FolioCloseGuard $closeGuard,
        private NextDocumentNumber $nextDocumentNumber,
        private OnlineRefundLedger $onlineRefundLedger,
    ) {}

    public function __invoke(?User $actor, Property $property, ?Reservation $reservation, Folio $folio): FolioStatusResult
    {
        return DB::transaction(function () use ($actor, $property, $reservation, $folio): FolioStatusResult {
            $locked = Folio::query()
                ->where('property_id', $property->id)
                ->when(
                    $reservation !== null,
                    static fn ($query) => $query->where('reservation_id', $reservation->id),
                    static fn ($query) => $query->whereNotNull('event_id'),
                )
                ->whereKey($folio->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== FolioStatus::Open) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_NOT_OPEN);
            }

            if ($this->closeGuard->hasApplicableInHouseUnits($locked)) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_UNITS_IN_HOUSE);
            }

            if ($reservation !== null && $this->closeGuard->receivesIncomingScheduledCharges($property, $reservation, $locked)) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_RECEIVES_SCHEDULED);
            }

            if ($this->onlineRefundLedger->pendingOnFolio($locked)->isPositive()) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_ONLINE_REFUND_PENDING);
            }

            if ($this->folioBalance->forFolio($locked) !== '0.00') {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_BALANCE_NOT_ZERO);
            }

            $issued = ($this->nextDocumentNumber)($property, DocumentType::Invoice);
            $closedAt = now();

            FolioInvoiceIssue::query()->create([
                'property_id' => $property->id,
                'folio_id' => $locked->id,
                'invoice_number' => $issued->reference,
                'issued_at' => $closedAt,
                'issued_by' => $actor?->id,
                'created_at' => $closedAt,
            ]);

            $locked->status = FolioStatus::Closed;
            $locked->invoice_number = $issued->reference;
            $locked->closed_at = $closedAt;
            $locked->closed_by = $actor?->id;
            $locked->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('folio.closed')
                ->withProperties([
                    'property_id' => $property->id,
                    'folio_id' => $locked->id,
                    'invoice_number' => $issued->reference,
                ])
                ->log('Folio closed');

            return FolioStatusResult::ok($locked, $issued->reference);
        });
    }
}
