<?php

declare(strict_types=1);

namespace App\Services\Commissions;

use App\Enums\Commissions\PayoutVoucherStatus;
use App\Models\Commissions\PayoutVoucher;
use App\Models\Commissions\PropertyCommissionPeriod;
use App\Models\Property\Property;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What a property sees of its own payouts. Drafts never appear here.
 */
final class PropertyPayouts
{
    public function __construct(private readonly PayoutCycle $cycle) {}

    /**
     * @return array{currency: string, next: array{amount: string, due_on: string, status: string}, last: array{amount: string, paid_on: string, reference: string}|null}
     */
    public function summary(Property $property): array
    {
        return [
            'currency' => $property->settings->currency,
            'next' => $this->nextPayout($property),
            'last' => $this->lastPayout($property),
        ];
    }

    public function isShown(Property $property): bool
    {
        $today = $this->cycle->today()->toDateString();

        $vouchers = PayoutVoucher::query()->select('property_id')
            ->where('property_id', $property->id)
            ->whereIn('status', self::visibleStatuses());

        return PropertyCommissionPeriod::query()->select('property_id')
            ->where('property_id', $property->id)
            ->where('starts_on', '<=', $today)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $today))
            ->unionAll($vouchers)
            ->exists();
    }

    /** @return LengthAwarePaginator<int, PayoutVoucher> */
    public function vouchers(Property $property): LengthAwarePaginator
    {
        return PayoutVoucher::query()->where('property_id', $property->id)->whereIn('status', self::visibleStatuses())
            ->orderByDesc('period_end')->orderByDesc('id')
            ->paginate(25, ['id', 'number', 'period_start', 'period_end', 'due_on', 'amount', 'status', 'paid_on', 'paid_reference']);
    }

    /** A voucher the property may open. Drafts and other properties' vouchers answer 404. */
    public function voucher(Property $property, int $voucherId): PayoutVoucher
    {
        $voucher = PayoutVoucher::query()->where('property_id', $property->id)->whereKey($voucherId)
            ->whereIn('status', self::visibleStatuses())->first();

        return $voucher ?? throw (new ModelNotFoundException)->setModel(PayoutVoucher::class, [$voucherId]);
    }

    /** @return array{amount: string, due_on: string, status: string} */
    private function nextPayout(Property $property): array
    {
        $open = PayoutVoucher::query()->where('property_id', $property->id)
            ->whereIn('status', [PayoutVoucherStatus::Draft, PayoutVoucherStatus::Approved])
            ->orderBy('due_on')->orderBy('id')->first();
        if ($open !== null) {
            return ['amount' => (string) $open->amount, 'due_on' => $open->due_on->toDateString(), 'status' => $open->status->value];
        }

        // No voucher yet: forecast the coming cut-off from entries not in a voucher.
        $cutoff = $this->cycle->currentEndOn($this->cycle->today());
        $forecast = DB::table('commission_entries as entry')
            ->where('entry.property_id', $property->id)->where('entry.due_date', '<=', $cutoff->toDateString())
            ->whereNotExists(fn (Builder $links) => $links->from('payout_voucher_entries as membership')
                ->whereColumn('membership.commission_entry_id', 'entry.id'))
            ->selectRaw('coalesce(sum(entry.amount), 0.00)::text as amount')->value('amount');

        return ['amount' => (string) $forecast, 'due_on' => $this->cycle->payoutDate($cutoff)->toDateString(), 'status' => 'forecast'];
    }

    /** @return array{amount: string, paid_on: string, reference: string}|null */
    private function lastPayout(Property $property): ?array
    {
        $paid = PayoutVoucher::query()->where('property_id', $property->id)->where('status', PayoutVoucherStatus::Paid)
            ->orderByDesc('paid_on')->orderByDesc('id')->first();

        return $paid === null ? null : [
            'amount' => (string) $paid->amount,
            'paid_on' => $paid->paid_on->toDateString(),
            'reference' => (string) $paid->paid_reference,
        ];
    }

    /** @return list<PayoutVoucherStatus> */
    private static function visibleStatuses(): array
    {
        return array_values(array_filter(PayoutVoucherStatus::cases(), fn (PayoutVoucherStatus $status): bool => $status->isVisibleToProperty()));
    }
}
