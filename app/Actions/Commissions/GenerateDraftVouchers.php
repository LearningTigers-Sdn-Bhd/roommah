<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Data\Commissions\CommissionEntryInputData;
use App\Enums\Commissions\CommissionEntryType;
use App\Enums\Commissions\PayoutVoucherStatus;
use App\Models\Commissions\CommissionEntry;
use App\Models\Commissions\PayoutVoucher;
use App\Models\Property\Property;
use App\Services\Commissions\PayoutCycle;
use App\Services\Folio\OpenBusinessDate;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class GenerateDraftVouchers
{
    public const string CARRY_LIMIT = '50.00';

    public const int MAX_CARRIES_IN_A_ROW = 2;

    public function __construct(private PayoutCycle $cycle, private PostCommissionEntry $post, private OpenBusinessDate $businessDate) {}

    public function __invoke(Property $property, CarbonImmutable $day): ?PayoutVoucher
    {
        return DB::transaction(function () use ($property, $day): ?PayoutVoucher {
            if ($this->businessDate->lockForProperty($property->id) === null) {
                return null;
            }

            $end = $this->cycle->lastEndedOn($day);
            if (PayoutVoucher::query()->where('property_id', $property->id)->where('period_end', $end->toDateString())->exists()) {
                return null;
            }

            $entries = CommissionEntry::query()->where('property_id', $property->id)->where('due_date', '<=', $end->toDateString())
                ->whereNotExists(fn (Builder $links) => $links->from('payout_voucher_entries')->where('property_id', $property->id)
                    ->whereColumn('commission_entry_id', 'commission_entries.id'))->get(['id', 'amount']);
            if ($entries->isEmpty()) {
                return null;
            }

            $amount = $entries->reduce(fn (BigDecimal $sum, CommissionEntry $entry): BigDecimal => $sum->plus($entry->amount), BigDecimal::zero());
            $carry = $this->shouldCarry($property, $amount);
            $voucher = $this->create($property, $end, $amount, $carry);
            foreach ($entries as $entry) {
                $this->link($voucher, $entry);
            }
            if ($carry) {
                $this->carry($property, $voucher, $amount, $end);
            }

            return $voucher;
        });
    }

    private function shouldCarry(Property $property, BigDecimal $amount): bool
    {
        if ($property->settings->currency !== 'MYR' || ! $amount->isNegative() || ! $amount->isGreaterThan('-'.self::CARRY_LIMIT)) {
            return false;
        }

        $previous = PayoutVoucher::query()->where('property_id', $property->id)->latest('period_end')->limit(self::MAX_CARRIES_IN_A_ROW)->pluck('status');

        return $previous->filter(fn (PayoutVoucherStatus $status): bool => $status === PayoutVoucherStatus::CarriedForward)->count() < self::MAX_CARRIES_IN_A_ROW;
    }

    private function create(Property $property, CarbonImmutable $end, BigDecimal $amount, bool $carry): PayoutVoucher
    {
        return PayoutVoucher::query()->create([
            'property_id' => $property->id,
            'number' => 'PV-'.$end->format('Ym').'-'.$property->code,
            'period_start' => $this->cycle->startOf($end),
            'period_end' => $end,
            'due_on' => $this->cycle->payoutDate($end),
            'amount' => (string) $amount,
            'status' => $carry ? PayoutVoucherStatus::CarriedForward : PayoutVoucherStatus::Draft,
        ]);
    }

    private function carry(Property $property, PayoutVoucher $voucher, BigDecimal $amount, CarbonImmutable $end): void
    {
        $money = Money::of($amount, 'MYR');
        $out = ($this->post)($property, new CommissionEntryInputData(
            CommissionEntryType::CarriedForward, $money->negated(), idempotencyKey: 'carried-out:'.$voucher->id,
        ));
        $this->link($voucher, $out);
        ($this->post)($property, new CommissionEntryInputData(
            CommissionEntryType::CarriedForward, $money, idempotencyKey: 'carried:'.$voucher->id, dueDate: $end->addDay(),
        ));
    }

    private function link(PayoutVoucher $voucher, CommissionEntry $entry): void
    {
        DB::table('payout_voucher_entries')->insert([
            'property_id' => $voucher->property_id,
            'payout_voucher_id' => $voucher->id,
            'commission_entry_id' => $entry->id,
        ]);
    }
}
