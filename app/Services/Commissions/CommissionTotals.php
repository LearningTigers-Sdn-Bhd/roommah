<?php

declare(strict_types=1);

namespace App\Services\Commissions;

use App\Data\Commissions\CommissionTotalsData;
use App\Enums\Commissions\CommissionEntryType;
use App\Enums\Commissions\PayoutVoucherStatus;
use App\Enums\Payments\GatewayPaymentStatus;
use App\Enums\Payments\GatewayRefundStatus;
use App\Enums\Payments\PaymentMode;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

final class CommissionTotals
{
    public function __construct(private readonly PayoutCycle $cycle) {}

    /** @return list<CommissionTotalsData> */
    public function for(?int $propertyId = null): array
    {
        $cutoff = $this->cycle->currentEndOn($this->cycle->today());
        $forecastDueOn = $this->cycle->payoutDate($cutoff)->toDateString();
        $balances = $this->balances($propertyId, $cutoff->toDateString());
        $open = $this->openVouchers($propertyId);
        $held = $balances->contains('currency', 'MYR') ? $this->heldOutsideLedger($propertyId) : '0.00';

        $totals = $balances->map(static function (stdClass $row) use ($open, $held, $forecastDueOn): CommissionTotalsData {
            $next = $open->get($row->currency);

            return new CommissionTotalsData(
                currency: $row->currency,
                cashLiability: $row->currency === 'MYR' ? (string) BigDecimal::of($row->positive)->plus($held) : $row->positive,
                immediatePayable: $next->amount ?? $row->forecast,
                payableOn: $next->due_on ?? $forecastDueOn,
                owedToRoommah: $row->negative,
                propertiesOwing: (int) $row->owing,
            );
        });

        return array_values($totals->all());
    }

    /** @return Collection<int, stdClass> */
    private function balances(?int $propertyId, string $cutoff): Collection
    {
        $byProperty = DB::table('commission_entries as entry')
            ->leftJoin('payout_voucher_entries as membership', fn (JoinClause $join) => $join
                ->on('membership.commission_entry_id', '=', 'entry.id')->on('membership.property_id', '=', 'entry.property_id'))
            ->leftJoin('payout_vouchers as voucher', fn (JoinClause $join) => $join
                ->on('voucher.id', '=', 'membership.payout_voucher_id')->on('voucher.property_id', '=', 'membership.property_id'))
            ->when($propertyId !== null, fn (Builder $query) => $query->where('entry.property_id', $propertyId))
            ->where(fn (Builder $query) => $query->whereNull('membership.commission_entry_id')
                ->orWhereIn('voucher.status', [PayoutVoucherStatus::Draft->value, PayoutVoucherStatus::Approved->value]))
            ->select('entry.property_id')->selectRaw('sum(entry.amount) as balance')
            ->selectRaw('sum(entry.amount) filter (where membership.commission_entry_id is null and entry.due_date <= ?) as forecast', [$cutoff])
            ->groupBy('entry.property_id');

        // Net within a property first; one property's debt cannot cancel another's cash.
        return DB::table('property_settings as settings')->leftJoinSub($byProperty, 'ledger', 'ledger.property_id', '=', 'settings.property_id')
            ->when($propertyId !== null, fn (Builder $query) => $query->where('settings.property_id', $propertyId))
            ->select('settings.currency')
            ->selectRaw('coalesce(sum(ledger.balance) filter (where ledger.balance > 0), 0.00)::text as positive')
            ->selectRaw('coalesce(-sum(ledger.balance) filter (where ledger.balance < 0), 0.00)::text as negative')
            ->selectRaw('coalesce(sum(ledger.forecast) filter (where ledger.forecast > 0), 0.00)::text as forecast')
            ->selectRaw('count(*) filter (where ledger.balance < 0) as owing')
            ->groupBy('settings.currency')->orderBy('settings.currency')->get();
    }

    /** @return Collection<string, stdClass> */
    private function openVouchers(?int $propertyId): Collection
    {
        $outstanding = DB::table('payout_vouchers as voucher')
            ->join('property_settings as settings', 'settings.property_id', '=', 'voucher.property_id')
            ->whereIn('voucher.status', [PayoutVoucherStatus::Draft->value, PayoutVoucherStatus::Approved->value])
            ->when($propertyId !== null, fn (Builder $query) => $query->where('voucher.property_id', $propertyId))
            ->select('settings.currency', 'voucher.due_on', 'voucher.amount')
            ->selectRaw('min(voucher.due_on) over (partition by settings.currency) as next_due_on');

        return DB::query()->fromSub($outstanding, 'open_vouchers')->whereColumn('due_on', 'next_due_on')
            ->select('currency', 'due_on')->selectRaw('coalesce(sum(amount) filter (where amount > 0), 0.00)::text as amount')
            ->groupBy('currency', 'due_on')->get()->keyBy('currency');
    }

    private function heldOutsideLedger(?int $propertyId): string
    {
        $refunds = DB::table('gateway_refunds as refund')
            ->where('refund.status', GatewayRefundStatus::Processed->value)
            ->groupBy('refund.property_id', 'refund.gateway_payment_id')
            ->select('refund.property_id', 'refund.gateway_payment_id')->selectRaw('sum(refund.amount) as refunded');

        return DB::table('gateway_payments as payment')
            ->join('booking_holds as hold', fn (JoinClause $join) => $join->on('hold.id', '=', 'payment.booking_hold_id')
                ->on('hold.property_id', '=', 'payment.property_id'))
            ->join('reservations as reservation', fn (JoinClause $join) => $join->on('reservation.id', '=', 'hold.reservation_id')
                ->on('reservation.property_id', '=', 'payment.property_id'))
            ->join('property_settings as settings', 'settings.property_id', '=', 'payment.property_id')
            ->where('settings.currency', 'MYR')->where('payment.mode', PaymentMode::Live->value)->where('payment.status', GatewayPaymentStatus::Paid->value)
            ->when($propertyId !== null, fn (Builder $query) => $query->where('payment.property_id', $propertyId))
            ->whereNotExists(fn (Builder $entries) => $entries->from('commission_entries as collected')->whereColumn('collected.property_id', 'payment.property_id')
                ->whereColumn('collected.gateway_payment_id', 'payment.id')->where('collected.type', CommissionEntryType::Collected->value))
            ->leftJoinSub($refunds, 'refunds', fn (JoinClause $join) => $join
                ->on('refunds.property_id', '=', 'payment.property_id')->on('refunds.gateway_payment_id', '=', 'payment.id'))
            ->selectRaw('coalesce(sum(payment.amount - coalesce(refunds.refunded, 0)), 0.00)::text as held')
            ->first()->held;
    }
}
