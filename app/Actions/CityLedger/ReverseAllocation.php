<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Models\CityLedger\ArAllocation;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\CityLedger\ArPaymentResult;
use App\Services\Folio\OpenBusinessDate;
use Illuminate\Support\Facades\DB;

/**
 * Reverses an allocation with a required reason. The money returns to the payment as unallocated credit, and the
 * invoice becomes Open again when it owes money. The original row stays intact.
 */
final class ReverseAllocation
{
    public function __construct(private OpenBusinessDate $businessDate) {}

    public function __invoke(User $actor, ArAllocation $allocation, string $reason): ArPaymentResult
    {
        return DB::transaction(function () use ($actor, $allocation, $reason): ArPaymentResult {
            $postedOn = $this->businessDate->lockForProperty($allocation->property_id);
            if ($postedOn === null) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_NO_BUSINESS_DATE);
            }

            // Payment first, then the allocation and invoice: the same order allocating takes.
            $payment = ArPayment::query()->where('property_id', $allocation->property_id)->lockForUpdate()->findOrFail($allocation->ar_payment_id);
            $locked = ArAllocation::query()->where('property_id', $allocation->property_id)->lockForUpdate()->findOrFail($allocation->id);

            if ($locked->reversed_at !== null) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_ALREADY_REVERSED);
            }

            $trimmed = trim($reason);

            if ($trimmed === '') {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_REASON_REQUIRED);
            }

            $invoice = ArInvoice::query()->where('property_id', $allocation->property_id)->lockForUpdate()->findOrFail($locked->ar_invoice_id);

            DB::table('ar_reversals')->insert([
                'property_id' => $locked->property_id,
                'allocation_id' => $locked->id,
                'posted_on' => $postedOn->toDateString(),
                'created_by' => $actor->id,
                'created_at' => now(),
                'reason' => $trimmed,
            ]);

            activity()
                ->performedOn($payment->company()->firstOrFail())
                ->causedBy($actor)
                ->event('ar_allocation.reversed')
                ->withProperties([
                    'property_id' => $payment->property_id,
                    'ar_payment_id' => $payment->id,
                    'ar_invoice_id' => $invoice->id,
                    'ar_allocation_id' => $locked->id,
                    'amount' => (string) $locked->amount,
                    'reason' => $trimmed,
                ])
                ->tap(static function (Activity $activity) use ($payment): void {
                    $activity->property_id = $payment->property_id;
                })
                ->log('City ledger allocation reversed');

            return ArPaymentResult::done($payment);
        });
    }
}
