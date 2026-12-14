<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Models\CityLedger\ArInvoice;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\CityLedger\ArInvoiceResult;
use App\Services\CityLedger\ArInvoiceVoidCheck;
use App\Services\Folio\OpenBusinessDate;
use Illuminate\Support\Facades\DB;

/**
 * Voids an AR invoice or a credit note. An invoice can be voided only while Open with no live credit notes and no
 * active allocations. Voiding a credit note puts its invoice back to Open when it owes money again. The folio is
 * not touched; use VoidInvoiceAndReopenFolio to redo the settlement.
 */
final class VoidArInvoice
{
    public function __construct(private OpenBusinessDate $businessDate, private ArInvoiceVoidCheck $voidCheck) {}

    public function __invoke(User $actor, ArInvoice $invoice): ArInvoiceResult
    {
        return DB::transaction(function () use ($actor, $invoice): ArInvoiceResult {
            $postedOn = $this->businessDate->lockForProperty($invoice->property_id);
            if ($postedOn === null) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $locked = ArInvoice::query()->where('property_id', $invoice->property_id)->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->status === ArInvoiceStatus::Void) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_ALREADY_VOID);
            }

            $blocked = $this->voidCheck->blockedBy($locked);

            if ($blocked !== null) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_INVOICE_NOT_VOIDABLE, [$blocked]);
            }

            DB::table('ar_reversals')->insert([
                'property_id' => $locked->property_id,
                'invoice_id' => $locked->id,
                'posted_on' => $postedOn->toDateString(),
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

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

            return ArInvoiceResult::done($locked->refresh());
        });
    }
}
