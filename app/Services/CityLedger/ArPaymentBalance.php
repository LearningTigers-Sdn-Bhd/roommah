<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Models\CityLedger\ArAllocation;
use App\Models\CityLedger\ArPayment;
use Brick\Math\BigDecimal;

/**
 * How much of an AR payment is still unallocated. Zero once the payment is voided.
 */
final class ArPaymentBalance
{
    public function unallocated(ArPayment $payment): string
    {
        if ($payment->voided_at !== null) {
            return '0.00';
        }

        $allocated = (string) ArAllocation::query()
            ->where('property_id', $payment->property_id)
            ->where('ar_payment_id', $payment->id)
            ->active()
            ->selectRaw('COALESCE(SUM(amount), 0)::numeric(14, 2) AS allocated')
            ->value('allocated');

        return (string) BigDecimal::of((string) $payment->amount)->minus($allocated)->toScale(2);
    }

    /**
     * Unallocated money per payment for one company, keyed by payment id.
     *
     * @param  list<int>  $paymentIds
     * @return array<int, string>
     */
    public function unallocatedFor(int $propertyId, array $paymentIds): array
    {
        if ($paymentIds === []) {
            return [];
        }

        $payments = ArPayment::query()
            ->where('property_id', $propertyId)
            ->whereIn('id', $paymentIds)
            ->whereNull('voided_at')
            ->pluck('amount', 'id');

        $allocated = ArAllocation::query()
            ->where('property_id', $propertyId)
            ->whereIn('ar_payment_id', $paymentIds)
            ->active()
            ->groupBy('ar_payment_id')
            ->selectRaw('ar_payment_id, SUM(amount)::numeric(14, 2) AS total')
            ->pluck('total', 'ar_payment_id');

        $figures = [];

        foreach ($paymentIds as $id) {
            $figures[$id] = $payments->has($id)
                ? (string) BigDecimal::of((string) $payments[$id])->minus((string) ($allocated[$id] ?? '0'))->toScale(2)
                : '0.00';
        }

        return $figures;
    }
}
