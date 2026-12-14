<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Catalogues\SystemTransactionCode as Code;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportGroup;
use App\Enums\Reports\ReportKey;
use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Daily report › Revenue: one row for each date, or for each month with `group=month`, with one column for each revenue
 * bucket and one for each tax of the property. Total is the net figure, so the columns add up to the ledger for the
 * same dates. Migrated lines and the Opening balance code stay out, as everywhere. A tax line whose code has no tax is
 * left out of every column and the total.
 */
final class DailyRevenueReport extends AbstractReport implements HasTotals
{
    private int $distinctBookings = 0;

    public function __construct(private RevenueLedger $ledger) {}

    public function key(): ReportKey
    {
        return ReportKey::DailyRevenue;
    }

    public function label(): string
    {
        return __('Daily revenue');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Revenue;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Landscape;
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
        $columns = [
            new ReportColumn('period', __('Date'), ColumnAlign::Left),
            new ReportColumn('bookings', __('Bkgs'), ColumnAlign::Right),
            new ReportColumn('accommodation', __('Accommodation'), ColumnAlign::Right, money: true),
            new ReportColumn('day_use', __('Day use'), ColumnAlign::Right, money: true),
            new ReportColumn('fees', __('Fees'), ColumnAlign::Right, money: true),
            new ReportColumn('extras', __('Extras'), ColumnAlign::Right, money: true),
        ];

        foreach (Tax::query()->where('property_id', $property->id)->orderBy('name')->get(['code', 'name']) as $tax) {
            $columns[] = new ReportColumn('tax:'.$tax->code, $tax->name, ColumnAlign::Right, money: true);
        }

        return [...$columns,
            new ReportColumn('adjustments', __('Adjustments'), ColumnAlign::Right, money: true),
            new ReportColumn('total', __('Total'), ColumnAlign::Right, money: true),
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
        $taxes = Tax::query()->where('property_id', $property->id)->get(['code', 'transaction_code_id'])->keyBy('transaction_code_id');
        $bookings = $this->ledger->bookingCountsBetween($property, $from, $to, $group === ReportGroup::Month);
        $this->distinctBookings = array_sum($this->ledger->bookingCountsBetween($property, $from, $to));
        $buckets = [];

        foreach ($this->ledger->bucketLinesBetween($property, $from, $to) as $line) {
            $period = CarbonImmutable::parse($line['date'])->format($group === ReportGroup::Month ? 'Y-m' : 'Y-m-d');
            $buckets[$period] ??= new RevenueBucket;
            $amount = BigDecimal::of($line['amount']);
            $bucket = $this->bucketOf($line['kind'], $line['category'], $line['system_key']);

            if ($bucket === 'tax') {
                $tax = $taxes->get($line['code_id']);

                if ($tax !== null) {
                    $buckets[$period]->addTax($tax->code, $amount);
                }

                continue;
            }

            $buckets[$period]->add($bucket, $amount);
        }

        foreach (array_keys($bookings) as $period) {
            $buckets[$period] ??= new RevenueBucket;
        }

        ksort($buckets);

        if ($rowKeys !== null) {
            $buckets = array_intersect_key($buckets, array_flip(array_map('strval', $rowKeys)));
        }

        $rows = [];

        foreach ($buckets as $period => $bucket) {
            $periodDate = CarbonImmutable::parse($period.($group === ReportGroup::Month ? '-01' : ''));
            $amounts = $bucket->amounts();
            $cells = [
                'period' => $periodDate->format($group === ReportGroup::Month ? 'M Y' : 'j M Y'),
                'bookings' => (string) ($bookings[$period] ?? 0),
            ];
            $values = ['period' => $period, 'bookings' => $bookings[$period] ?? 0];

            foreach ($amounts as $key => $amount) {
                $cells[$key] = Money::display(Money::format($amount));
                $values[$key] = (float) Money::format($amount);
            }

            foreach ($taxes as $tax) {
                $amount = Money::format($bucket->taxes[$tax->code] ?? BigDecimal::zero());
                $cells['tax:'.$tax->code] = Money::display($amount);
                $values['tax:'.$tax->code] = (float) $amount;
            }

            $rows[] = new ArrayReportRow($period, $cells, $values);
        }

        return $rows;
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $figures = [];

        foreach ($rows as $row) {
            foreach ($row->values() as $key => $value) {
                if ($key === 'period') {
                    continue;
                }

                $figures[$key] = ($figures[$key] ?? BigDecimal::zero())->plus((string) $value);
            }
        }

        $figures['period'] = null;

        if (isset($figures['bookings'])) {
            $figures['bookings'] = $this->distinctBookings;
        }

        return new ReportTotals(array_map(
            static fn ($value) => $value instanceof BigDecimal ? Money::format($value) : (int) $value,
            $figures,
        ));
    }

    /**
     * The bucket of a line: accommodation, day use, fees, extras, adjustments, or tax.
     */
    private function bucketOf(string $kind, string $category, ?string $systemKey): string
    {
        if ($kind === 'tax') {
            return 'tax';
        }

        if ($kind === 'adjustment') {
            return 'adjustments';
        }

        return match (true) {
            $systemKey === Code::DayUseRevenue->value => 'day_use',
            $category === TransactionCategory::Room->value => 'accommodation',
            $category === TransactionCategory::Fee->value => 'fees',
            default => 'extras',
        };
    }
}
