<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportGroup;
use App\Enums\Reports\ReportKey;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Revenue by transaction code, read live from the ledger for every date in the range, open or closed: one row for each
 * date and code, or for each month and code with `group=month`. Payments are not revenue and are not counted. A month
 * holds only the dates inside the range. Every amount comes from `RevenueLedger`, the one definition of a revenue line.
 */
final class RevenueReport extends AbstractReport implements HasTotals
{
    public function __construct(private RevenueLedger $ledger) {}

    public function key(): ReportKey
    {
        return ReportKey::Revenue;
    }

    public function label(): string
    {
        return __('Revenue');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Revenue;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Portrait;
    }

    public function maxRangeDays(): int
    {
        return 366;
    }

    /**
     * @return list<ReportGroup>
     */
    public function groups(): array
    {
        return [ReportGroup::Day, ReportGroup::Month];
    }

    public function defaultSort(): string
    {
        return 'period';
    }

    /**
     * @return list<ReportColumn>
     */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('period', __('Date / month'), ColumnAlign::Left),
            new ReportColumn('code', __('Code'), ColumnAlign::Left),
            new ReportColumn('description', __('Description'), ColumnAlign::Left),
            new ReportColumn('lines', __('Lines'), ColumnAlign::Right),
            new ReportColumn('quantity', __('Quantity sold'), ColumnAlign::Right),
            new ReportColumn('amount', __('Amount'), ColumnAlign::Right, money: true),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $group = $filters->group ?? ReportGroup::Day;
        $from = CarbonImmutable::parse($filters->from);
        $to = CarbonImmutable::parse($filters->to);
        $lines = $this->ledger->between($property, $from, $to);
        $codes = TransactionCode::query()
            ->where('property_id', $property->id)
            ->whereIn('id', array_values(array_unique(array_column($lines, 'code_id'))))
            ->get(['id', 'code', 'name'])
            ->keyBy('id');

        /** @var array<string, array{period: string, code_id: int, lines: int, quantity: int, amount: BigDecimal}> $buckets */
        $buckets = [];

        foreach ($lines as $line) {
            $period = CarbonImmutable::parse($line['date'])->format($group === ReportGroup::Month ? 'Y-m' : 'Y-m-d');
            $key = "{$period}:{$line['code_id']}";
            $bucket = $buckets[$key] ?? ['period' => $period, 'code_id' => $line['code_id'], 'lines' => 0, 'quantity' => 0, 'amount' => BigDecimal::zero()];
            $buckets[$key] = [
                ...$bucket,
                'lines' => $bucket['lines'] + $line['line_count'],
                'quantity' => $bucket['quantity'] + $line['quantity'],
                'amount' => $bucket['amount']->plus($line['amount']),
            ];
        }

        if ($rowKeys !== null) {
            $buckets = array_intersect_key($buckets, array_flip(array_map('strval', $rowKeys)));
        }

        $rows = [];

        foreach ($buckets as $key => $bucket) {
            $code = $codes->get($bucket['code_id']);
            $periodDate = CarbonImmutable::parse($bucket['period'].($group === ReportGroup::Month ? '-01' : ''));
            $amount = Money::format($bucket['amount']);
            $rows[] = new ArrayReportRow($key, [
                'period' => $periodDate->format($group === ReportGroup::Month ? 'M Y' : 'j M Y'),
                'code' => (string) ($code->code ?? ''),
                'description' => (string) ($code->name ?? ''),
                'lines' => (string) $bucket['lines'],
                'quantity' => (string) $bucket['quantity'],
                'amount' => Money::display($amount),
            ], [
                'period' => $bucket['period'],
                'code' => (string) ($code->code ?? ''),
                'description' => (string) ($code->name ?? ''),
                'lines' => $bucket['lines'],
                'quantity' => $bucket['quantity'],
                'amount' => $amount,
            ]);
        }

        return $rows;
    }

    /**
     * @param  list<ReportRow>  $rows
     * @return array<string, mixed>
     */
    public function chart(Property $property, ReportFilters $filters, array $rows): array
    {
        return (new RevenueChart)->make($rows);
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $amount = BigDecimal::zero();
        $lines = 0;
        $quantity = 0;

        foreach ($rows as $row) {
            $amount = $amount->plus((string) $row->values()['amount']);
            $lines += (int) $row->values()['lines'];
            $quantity += (int) $row->values()['quantity'];
        }

        return new ReportTotals([
            'period' => null,
            'code' => null,
            'description' => null,
            'lines' => $lines,
            'quantity' => $quantity,
            'amount' => Money::format($amount->toScale(2, RoundingMode::HalfUp)),
        ]);
    }
}
