<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportRow;
use Brick\Math\BigDecimal;

/**
 * The two cards above Revenue: the codes ranked by amount, and the total of each day or month. It reads the rows the
 * page already built and adds them up to the table's total.
 */
final class RevenueChart
{
    public const int TOP_CODES = 8;

    /**
     * @param  list<ReportRow>  $rows
     * @return array{codes: list<array{label: string, value: string}>, periods: list<array{label: string, value: string}>}
     */
    public function make(array $rows): array
    {
        $codes = [];
        $periods = [];

        foreach ($rows as $row) {
            $values = $row->values();
            $code = (string) ($values['code'] ?? '');
            $amount = BigDecimal::of((string) $values['amount']);
            $codes[$code] = ($codes[$code] ?? BigDecimal::zero())->plus($amount);
            $period = (string) ($values['period'] ?? '');
            $periods[$period] = ($periods[$period] ?? BigDecimal::zero())->plus($amount);
        }

        uasort($codes, static fn (BigDecimal $a, BigDecimal $b): int => $b->compareTo($a));
        ksort($periods);
        $top = array_slice($codes, 0, self::TOP_CODES, true);
        $rest = array_reduce(array_slice($codes, self::TOP_CODES), static fn (BigDecimal $sum, BigDecimal $value): BigDecimal => $sum->plus($value), BigDecimal::zero());
        $ranking = [];

        foreach ($top as $code => $amount) {
            $ranking[] = ['label' => (string) $code, 'value' => Money::format($amount)];
        }

        if (count($codes) > self::TOP_CODES && ! $rest->isZero()) {
            $ranking[] = ['label' => __('Other codes'), 'value' => Money::format($rest)];
        }

        return [
            'codes' => $ranking,
            'periods' => array_map(
                static fn (string $period, BigDecimal $amount): array => ['label' => $period, 'value' => Money::format($amount)],
                array_keys($periods),
                array_values($periods),
            ),
        ];
    }
}
