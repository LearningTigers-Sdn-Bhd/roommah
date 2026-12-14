<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Catalogues\SystemTransactionCode as Code;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class HistoryForecastMoney
{
    public function __construct(private RevenueLedger $ledger) {}

    /**
     * The posted room, food, other, tax and receipts of each date.
     *
     * @return array<string, array{room: BigDecimal, food: BigDecimal, other: BigDecimal, tax: BigDecimal, receipts: ?string}>
     */
    public function postedMoney(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $room = $this->ledger->codeRevenueBetween($property, Code::RoomRevenue, $from, $to);
        $food = $this->ledger->revenueOfCodesBetween($property, array_values(array_map(intval(...), DB::table('transaction_codes')
            ->where('property_id', $property->id)->where('category', 'food_and_beverage')->pluck('id')->all())), $from, $to);
        $receipts = $this->ledger->receiptsBetween($property, $from, $to);
        $totals = [];

        foreach ($this->ledger->bucketLinesBetween($property, $from, $to) as $line) {
            $date = $line['date'];
            $totals[$date] ??= ['room' => BigDecimal::zero(), 'food' => BigDecimal::zero(), 'other' => BigDecimal::zero(), 'tax' => BigDecimal::zero(), 'receipts' => null];
            $amount = BigDecimal::of($line['amount']);

            if ($line['kind'] === TransactionKind::Tax->value) {
                $totals[$date]['tax'] = $totals[$date]['tax']->plus($amount);
            } else {
                // Subtract the net room and food buckets below, including discounts posted under other codes.
                $totals[$date]['other'] = $totals[$date]['other']->plus($amount);
            }
        }

        foreach ($room as $date => $amount) {
            $totals[$date] ??= ['room' => BigDecimal::zero(), 'food' => BigDecimal::zero(), 'other' => BigDecimal::zero(), 'tax' => BigDecimal::zero(), 'receipts' => null];
            $totals[$date]['room'] = BigDecimal::of($amount);
            $totals[$date]['other'] = $totals[$date]['other']->minus($amount);
        }

        foreach ($food as $date => $amount) {
            $totals[$date] ??= ['room' => BigDecimal::zero(), 'food' => BigDecimal::zero(), 'other' => BigDecimal::zero(), 'tax' => BigDecimal::zero(), 'receipts' => null];
            $totals[$date]['food'] = BigDecimal::of($amount);
            $totals[$date]['other'] = $totals[$date]['other']->minus($amount);
        }

        foreach ($receipts as $date => $amount) {
            $totals[$date] ??= ['room' => BigDecimal::zero(), 'food' => BigDecimal::zero(), 'other' => BigDecimal::zero(), 'tax' => BigDecimal::zero(), 'receipts' => null];
            $totals[$date]['receipts'] = $amount;
        }

        return $totals;
    }

    /**
     * @param  array{room: BigDecimal, food: BigDecimal, other: BigDecimal, tax: BigDecimal, receipts: ?string}|null  $posted
     * @param  array{room: BigDecimal, extra: BigDecimal, food: BigDecimal, tax: BigDecimal}|null  $forecast
     * @return array{room: BigDecimal, food: BigDecimal, other: BigDecimal, tax: BigDecimal, receipts: ?string}|null
     */
    public function combine(?array $posted, ?array $forecast): ?array
    {
        if ($posted === null) {
            return $forecast === null ? null : [
                'room' => $forecast['room'],
                'food' => $forecast['food'],
                'other' => $forecast['extra']->minus($forecast['food']),
                'tax' => $forecast['tax'],
                'receipts' => null,
            ];
        }

        if ($forecast === null) {
            return $posted;
        }

        return [
            'room' => $posted['room']->plus($forecast['room']),
            'food' => $posted['food']->plus($forecast['food']),
            'other' => $posted['other']->plus($forecast['extra'])->minus($forecast['food']),
            'tax' => $posted['tax']->plus($forecast['tax']),
            'receipts' => $posted['receipts'],
        ];
    }
}
