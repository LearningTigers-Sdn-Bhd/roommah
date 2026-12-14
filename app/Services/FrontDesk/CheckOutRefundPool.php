<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Data\FrontDesk\CheckOutRefundPartData;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Payments\PaymentStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Services\Payments\OnlineRefundLedger;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Calculates refundable payments, deposit pools, and deterministic refund splits for check-out settlement.
 */
final class CheckOutRefundPool
{
    /**
     * @param  Collection<int, Folio>  $folios
     * @return Collection<int, Payment>
     */
    public function refundPool(Collection $folios): Collection
    {
        $payments = $this->heldPayments($folios);

        return $payments->filter(static fn (Payment $payment): bool => $payment->purpose === PaymentPurpose::SecurityDeposit)
            ->concat($payments->reject(static fn (Payment $payment): bool => $payment->purpose === PaymentPurpose::SecurityDeposit))
            ->values();
    }

    /**
     * @param  Collection<int, Folio>  $folios
     * @return array{refundable: BigDecimal, default: BigDecimal, parts: list<CheckOutRefundPartData>, unrefundable: bool}
     */
    public function refunds(Collection $folios, BigDecimal $balance): array
    {
        $pool = $this->refundPool($folios);
        $refundable = $pool->reduce(
            fn (BigDecimal $sum, Payment $payment): BigDecimal => $sum->plus($this->refundable($payment)),
            BigDecimal::zero(),
        );
        $held = $pool->filter(static fn (Payment $payment): bool => $payment->purpose === PaymentPurpose::SecurityDeposit)
            ->reduce(
                fn (BigDecimal $sum, Payment $payment): BigDecimal => $sum->plus($this->refundable($payment)),
                BigDecimal::zero(),
            );

        $credit = $balance->isNegative() ? $balance->negated() : BigDecimal::zero();
        $unrefundable = $credit->isPositive() && $this->holdsUnrefundable($folios);
        $cap = $credit->isGreaterThan($held) ? $refundable : $held;
        $default = $unrefundable ? BigDecimal::zero() : ($credit->isLessThan($cap) ? $credit : $cap);
        $left = $default;
        $parts = [];

        foreach ($pool as $payment) {
            if ($left->isZero()) {
                break;
            }

            $avail = $this->refundable($payment);
            $part = $left->isLessThan($avail) ? $left : $avail;
            $parts[] = new CheckOutRefundPartData(
                purpose: $payment->purpose->label(),
                method: $payment->paymentMethod->name,
                reference: $payment->reference,
                amount: (string) $part->toScale(2),
            );
            $left = $left->minus($part);
        }

        return [
            'refundable' => $refundable,
            'default' => $default,
            'parts' => $parts,
            'unrefundable' => $unrefundable,
        ];
    }

    /**
     * @param  Collection<int, Folio>  $folios
     * @return Collection<int, Payment>
     */
    public function heldPayments(Collection $folios): Collection
    {
        $openIds = $folios->where('status', FolioStatus::Open)->pluck('id')->all();

        if ($openIds === []) {
            return collect();
        }

        return Payment::query()
            ->where('property_id', $folios->firstOrFail()->property_id)->whereIn('folio_id', $openIds)
            ->whereNull('refund_of_id')
            ->where('status', PaymentStatus::Completed->value)
            ->withSum('refunds', 'amount')
            ->withSum([OnlineRefundLedger::PENDING_SUM_RELATION => OnlineRefundLedger::pendingParts(...)], 'amount')
            ->with('paymentMethod')
            ->orderBy('id')
            ->get()
            ->filter(fn (Payment $payment): bool => $this->refundable($payment)->isPositive())
            ->values();
    }

    /**
     * @param  Collection<int, Folio>  $folios
     * @return Collection<int, Payment>
     */
    public function heldDeposits(Collection $folios): Collection
    {
        $folioIds = $folios->pluck('id')->all();

        if ($folioIds === []) {
            return collect();
        }

        return Payment::query()
            ->where('property_id', $folios->firstOrFail()->property_id)->whereIn('folio_id', $folioIds)
            ->whereNull('refund_of_id')
            ->where('purpose', PaymentPurpose::SecurityDeposit->value)
            ->where('status', PaymentStatus::Completed->value)
            ->withSum('refunds', 'amount')
            ->withSum([OnlineRefundLedger::PENDING_SUM_RELATION => OnlineRefundLedger::pendingParts(...)], 'amount')
            ->with('paymentMethod')
            ->orderBy('id')
            ->get()
            ->filter(fn (Payment $payment): bool => $this->refundable($payment)->isPositive())
            ->values();
    }

    /**
     * @param  Collection<int, Folio>  $folios
     */
    public function holdsUnrefundable(Collection $folios): bool
    {
        $openIds = $folios->where('status', FolioStatus::Open)->pluck('id')->all();

        if ($openIds === []) {
            return false;
        }

        $lines = FolioLine::query()
            ->where('property_id', $folios->firstOrFail()->property_id)->whereIn('folio_id', $openIds)
            ->where('kind', TransactionKind::Payment->value)
            ->whereNull('reversal_of_id')
            ->get();
        $reversed = FolioLine::query()
            ->where('property_id', $folios->firstOrFail()->property_id)->whereIn('folio_id', $openIds)
            ->whereNotNull('reversal_of_id')
            ->pluck('reversal_of_id')
            ->flip();
        $owned = Payment::query()
            ->where('property_id', $folios->firstOrFail()->property_id)->whereIn('folio_id', $openIds)
            ->pluck('folio_line_id')
            ->flip();

        return $lines->contains(static fn (FolioLine $line): bool => ! $reversed->has($line->id)
            && ! $owned->has($line->id)
            && BigDecimal::of((string) $line->amount)->isNegative())
            || Payment::query()
                ->where('property_id', $folios->firstOrFail()->property_id)->whereIn('folio_id', $openIds)
                ->whereNull('refund_of_id')
                ->where('status', '!=', PaymentStatus::Completed->value)
                ->exists();
    }

    public function refundable(Payment $payment): BigDecimal
    {
        $refunded = (string) ($payment->getAttribute('refunds_sum_amount') ?? '0');
        $pending = (string) ($payment->getAttribute('pending_refunds_sum_amount') ?? '0');

        return BigDecimal::of((string) $payment->amount)->minus($refunded)->minus($pending);
    }
}
