<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Models\CityLedger\ArAllocation;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\CityLedger\ArPaymentResult;
use Illuminate\Support\Facades\DB;

/**
 * Reverses an allocation with a required reason. The money returns to the payment as unallocated credit, and the
 * invoice becomes Open again when it owes money. The row stays; only the reversal columns are set, once.
 */
final class ReverseAllocation
{
    public function __construct(private AllocateArPayment $allocations) {}

    public function __invoke(User $actor, ArAllocation $allocation, string $reason): ArPaymentResult
    {
        return DB::transaction(function () use ($actor, $allocation, $reason): ArPaymentResult {
            // Payment first, then the allocation and invoice: the same order allocating takes.
            $payment = ArPayment::query()->lockForUpdate()->findOrFail($allocation->ar_payment_id);
            $locked = ArAllocation::query()->lockForUpdate()->findOrFail($allocation->id);

            if ($locked->reversed_at !== null) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_ALREADY_REVERSED);
            }

            $trimmed = trim($reason);

            if ($trimmed === '') {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_REASON_REQUIRED);
            }

            $invoice = ArInvoice::query()->lockForUpdate()->findOrFail($locked->ar_invoice_id);

            $locked->forceFill([
                'reversed_at' => now(),
                'reversed_by' => $actor->id,
                'reversal_reason' => $trimmed,
            ])->save();

            $this->allocations->syncInvoiceStatus($invoice);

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
                    'reason' => $locked->reversal_reason,
                ])
                ->tap(static function (Activity $activity) use ($payment): void {
                    $activity->property_id = $payment->property_id;
                })
                ->log('City ledger allocation reversed');

            return ArPaymentResult::done($payment);
        });
    }
}
