<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArAllocation;
use App\Models\CityLedger\ArInvoice;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\CityLedger\ArInvoiceBalance;
use App\Services\CityLedger\ArInvoiceResult;
use App\Services\CityLedger\ArInvoiceVoidCheck;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Voids an AR invoice or a credit note. An invoice can be voided only while Open with no live credit notes and no
 * active allocations. Voiding a credit note puts its invoice back to Open when it owes money again. The folio is
 * not touched; use VoidInvoiceAndReopenFolio to redo the settlement.
 */
final class VoidArInvoice
{
    public function __construct(
        private ArInvoiceBalance $arInvoiceBalance,
        private ArInvoiceVoidCheck $voidCheck,
    ) {}

    public function __invoke(User $actor, ArInvoice $invoice): ArInvoiceResult
    {
        return DB::transaction(function () use ($actor, $invoice): ArInvoiceResult {
            $locked = ArInvoice::query()->where('property_id', $invoice->property_id)->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->status === ArInvoiceStatus::Void) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_ALREADY_VOID);
            }

            $blocked = $this->voidCheck->blockedBy($locked);

            if ($blocked !== null) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_INVOICE_NOT_VOIDABLE, [$blocked]);
            }

            if ($locked->type === ArInvoiceType::Invoice
                && ($locked->status !== ArInvoiceStatus::Open
                    || $locked->creditNotes()->where('status', '<>', ArInvoiceStatus::Void->value)->exists()
                    || ArAllocation::query()->where('ar_invoice_id', $locked->id)->active()->exists())) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_INVOICE_NOT_VOIDABLE);
            }

            $wasCreditNote = $locked->type === ArInvoiceType::CreditNote;
            $parentId = $locked->credit_for_invoice_id;
            $locked->status = ArInvoiceStatus::Void;
            $locked->save();

            if ($wasCreditNote && $parentId !== null) {
                $parent = ArInvoice::query()->where('property_id', $locked->property_id)->lockForUpdate()->findOrFail($parentId);

                if ($parent->status === ArInvoiceStatus::Settled
                    && BigDecimal::of($this->arInvoiceBalance->forInvoice($parent))->isPositive()) {
                    $parent->status = ArInvoiceStatus::Open;
                    $parent->save();
                }
            }

            activity()
                ->performedOn($locked->company()->firstOrFail())
                ->causedBy($actor)
                ->event('ar_invoice.voided')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'ar_invoice_id' => $locked->id,
                    'number' => $locked->number,
                    'type' => $locked->type->value,
                    'amount' => $locked->amount,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('City ledger document voided');

            return ArInvoiceResult::done($locked);
        });
    }
}
