<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Models\CityLedger\ArAllocation;
use App\Models\CityLedger\ArPayment;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\CityLedger\ArPaymentResult;
use Illuminate\Support\Facades\DB;

/**
 * Voids a payment that has no active allocations. Reverse them first. The receipt number stays used.
 */
final class VoidArPayment
{
    public function __invoke(User $actor, ArPayment $payment): ArPaymentResult
    {
        return DB::transaction(function () use ($actor, $payment): ArPaymentResult {
            $locked = ArPayment::query()->where('property_id', $payment->property_id)->lockForUpdate()->findOrFail($payment->id);

            if ($locked->voided_at !== null) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_ALREADY_VOID);
            }

            if (ArAllocation::query()->where('ar_payment_id', $locked->id)->active()->exists()) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_PAYMENT_HAS_ALLOCATIONS);
            }

            $locked->forceFill(['voided_at' => now(), 'voided_by' => $actor->id])->save();

            activity()
                ->performedOn($locked->company()->firstOrFail())
                ->causedBy($actor)
                ->event('ar_payment.voided')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'ar_payment_id' => $locked->id,
                    'receipt_number' => $locked->receipt_number,
                    'amount' => (string) $locked->amount,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('City ledger payment voided');

            return ArPaymentResult::done($locked);
        });
    }
}
