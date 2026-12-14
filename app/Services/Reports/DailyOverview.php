<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Payments\PaymentStatus;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The two card rows of Daily report › Overview: revenue accrual (bookings with revenue, charges, adjustments, net) and
 * cashier activity (movements, collected, refunded, net at desk), for the dates. Only Completed payments count; a
 * refund subtracts. It reads the same ledger the financial reports do.
 */
final class DailyOverview
{
    public function __construct(private RevenueLedger $ledger) {}

    /**
     * @return array{bookings: int, charges: string, adjustments: string, net: string, movements: int, collected: string, refunded: string, net_at_desk: string}
     */
    public function forRange(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $charges = BigDecimal::zero();
        $adjustments = BigDecimal::zero();

        foreach ($this->ledger->bucketLinesBetween($property, $from, $to) as $line) {
            $amount = BigDecimal::of($line['amount']);
            if ($line['kind'] === 'adjustment') {
                $adjustments = $adjustments->plus($amount);
            } elseif (in_array($line['kind'], ['charge', 'tax'], true)) {
                $charges = $charges->plus($amount);
            }
        }

        $payments = $this->payments($property, $from, $to);
        $net = $charges->plus($adjustments);

        return [
            'bookings' => array_sum($this->ledger->bookingCountsBetween($property, $from, $to)),
            'charges' => (string) $charges->toScale(2, RoundingMode::HalfUp),
            'adjustments' => (string) $adjustments->toScale(2, RoundingMode::HalfUp),
            'net' => (string) $net->toScale(2, RoundingMode::HalfUp),
            ...$payments,
        ];
    }

    /**
     * @return array{movements: int, collected: string, refunded: string, net_at_desk: string}
     */
    private function payments(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = DB::table('payments')
            ->join('folio_lines', 'folio_lines.id', '=', 'payments.folio_line_id')
            ->where('payments.property_id', $property->id)
            ->where('folio_lines.property_id', $property->id)
            ->where('payments.status', PaymentStatus::Completed->value)
            ->whereBetween('folio_lines.posting_date', [$from->toDateString(), $to->toDateString()])
            ->groupByRaw('CASE WHEN payments.refund_of_id IS NULL THEN 0 ELSE 1 END')
            ->selectRaw('CASE WHEN payments.refund_of_id IS NULL THEN 0 ELSE 1 END as is_refund, COUNT(*) as entries, SUM(payments.amount) as amount')
            ->get();
        $collected = $refunded = BigDecimal::zero();
        $movements = 0;

        foreach ($rows as $row) {
            $movements += (int) $row->entries;
            if ((int) $row->is_refund === 1) {
                $refunded = $refunded->plus((string) $row->amount);
            } else {
                $collected = $collected->plus((string) $row->amount);
            }
        }

        return [
            'movements' => $movements,
            'collected' => (string) $collected->toScale(2, RoundingMode::HalfUp),
            'refunded' => (string) $refunded->toScale(2, RoundingMode::HalfUp),
            'net_at_desk' => (string) $collected->minus($refunded)->toScale(2, RoundingMode::HalfUp),
        ];
    }
}
