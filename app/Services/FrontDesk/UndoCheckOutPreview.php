<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Actions\FrontDesk\UnitStayResult;
use App\Data\FrontDesk\UnitUndoPreviewData;
use App\Enums\Folio\FolioType;
use App\Enums\Payments\PaymentStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Reservations\ReservationUnit;
use App\Services\BusinessDates\CurrentBusinessDate;

final class UndoCheckOutPreview
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private UndoCheckOutRule $undoCheckOutRule,
        private FrontDeskRefusals $refusals,
    ) {}

    public function forUnit(ReservationUnit $unit): UnitUndoPreviewData
    {
        $businessDate = $this->currentBusinessDate->get($unit->property()->firstOrFail());

        if ($businessDate === null) {
            return UnitUndoPreviewData::refused($this->refusals->message(UnitStayResult::REFUSAL_NO_BUSINESS_DATE));
        }

        $refusal = $this->undoCheckOutRule->refusal($unit, $businessDate);

        if ($refusal !== null) {
            return UnitUndoPreviewData::refused($this->refusals->message($refusal));
        }

        $reopens = array_values($this->undoCheckOutRule->foliosToReopen($unit)
            ->map(static fn (Folio $folio): string => $folio->invoice_number === null ? $folio->number : $folio->number.' · '.$folio->invoice_number)
            ->all());

        $unitFolioIds = $unit->folios()->where('type', FolioType::Unit->value)->pluck('id')->all();
        $postedLines = $unitFolioIds === []
            ? 0
            : FolioLine::query()->where('property_id', $unit->property_id)->whereIn('folio_id', $unitFolioIds)->count();
        $payments = $unitFolioIds === []
            ? 0
            : Payment::query()->where('property_id', $unit->property_id)->whereIn('folio_id', $unitFolioIds)->where('status', PaymentStatus::Completed->value)->count();

        return new UnitUndoPreviewData(allowed: true, error: null, reopens: $reopens, postedLines: $postedLines, payments: $payments);
    }
}
