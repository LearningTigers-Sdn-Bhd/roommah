<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportGroup;
use App\Enums\Reports\ReportKey;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tax collected, read from the folio lines of kind Tax by posting date: one row for each date and tax, or for each
 * month and tax with `group=month`. A tax is found by the transaction code of its lines. A tax line does not store its
 * base: it is the parent line plus the inline discounts under that parent, or blank for a flat tax. Reversals reduce
 * the date they were posted on.
 */
final class TaxReport extends AbstractReport implements HasTotals
{
    public function key(): ReportKey
    {
        return ReportKey::Tax;
    }

    public function label(): string
    {
        return __('Tax');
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
        return [
            new ReportColumn('period', __('Date / month'), ColumnAlign::Left),
            new ReportColumn('tax', __('Tax'), ColumnAlign::Left),
            new ReportColumn('registration', __('Registration no.'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('lines', __('Lines'), ColumnAlign::Right),
            new ReportColumn('base', __('Base'), ColumnAlign::Right, money: true),
            new ReportColumn('amount', __('Tax amount'), ColumnAlign::Right, money: true),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $group = $filters->group ?? ReportGroup::Day;
        $lines = $this->taxLines($property, $filters)
            ->groupBy('folio_lines.posting_date', 'folio_lines.transaction_code_id')
            ->orderBy('folio_lines.posting_date')
            ->orderBy('folio_lines.transaction_code_id')
            ->leftJoin('folio_lines as parent_lines', 'parent_lines.id', '=', 'folio_lines.parent_line_id')
            ->selectRaw('folio_lines.posting_date as date, folio_lines.transaction_code_id as code_id, SUM(folio_lines.amount) as amount, COUNT(*) as line_count, SUM(COALESCE(parent_lines.amount, 0) + (select COALESCE(SUM(adjustments.amount), 0) from folio_lines as adjustments where adjustments.parent_line_id = folio_lines.parent_line_id and adjustments.kind = ? and not exists (select 1 from folio_lines as discount_taxes where discount_taxes.parent_line_id = adjustments.id and discount_taxes.kind = ?))) as base', [TransactionKind::Adjustment->value, TransactionKind::Tax->value])
            ->toBase()
            ->get();

        $codeIds = array_values(array_map(intval(...), $lines->pluck('code_id')->unique()->all()));
        $taxes = Tax::query()->where('property_id', $property->id)->whereIn('transaction_code_id', $codeIds)->get()->keyBy('transaction_code_id');
        $codes = TransactionCode::query()->where('property_id', $property->id)->whereIn('id', $codeIds)->get(['id', 'name'])->keyBy('id');

        /** @var array<string, array{period: string, code_id: int, lines: int, amount: BigDecimal, base: BigDecimal}> $buckets */
        $buckets = [];

        foreach ($lines as $line) {
            $period = CarbonImmutable::parse((string) $line->date)->format($group === ReportGroup::Month ? 'Y-m' : 'Y-m-d');
            $codeId = (int) $line->code_id;
            $key = "{$period}:{$codeId}";
            $bucket = $buckets[$key] ?? ['period' => $period, 'code_id' => $codeId, 'lines' => 0, 'amount' => BigDecimal::zero(), 'base' => BigDecimal::zero()];
            $buckets[$key] = [
                ...$bucket,
                'lines' => $bucket['lines'] + (int) $line->line_count,
                'amount' => $bucket['amount']->plus((string) $line->amount),
                'base' => $bucket['base']->plus((string) $line->base),
            ];
        }

        if ($rowKeys !== null) {
            $buckets = array_intersect_key($buckets, array_flip(array_map('strval', $rowKeys)));
        }

        $rows = [];

        foreach ($buckets as $key => $bucket) {
            $tax = $taxes->get($bucket['code_id']);
            $percentage = $tax !== null && $tax->rate_type === TaxRateType::Percent;
            $base = $percentage ? Money::format($bucket['base']) : null;
            $amount = Money::format($bucket['amount']);
            $period = CarbonImmutable::parse($bucket['period'].($group === ReportGroup::Month ? '-01' : ''));
            $rows[] = new ArrayReportRow($key, [
                'period' => $period->format($group === ReportGroup::Month ? 'M Y' : 'j M Y'),
                'tax' => (string) ($tax->name ?? $codes->get($bucket['code_id'])->name ?? ''),
                'registration' => (string) ($tax->registration_number ?? ''),
                'lines' => (string) $bucket['lines'],
                'base' => $base === null ? '—' : Money::display($base),
                'amount' => Money::display($amount),
            ], [
                'period' => $bucket['period'],
                'tax' => (string) ($tax->name ?? $codes->get($bucket['code_id'])->name ?? ''),
                'registration' => (string) ($tax->registration_number ?? ''),
                'lines' => $bucket['lines'],
                'base' => $base === null ? '' : (float) $base,
                'amount' => (float) $amount,
            ]);
        }

        return $rows;
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $amount = BigDecimal::zero();
        $base = BigDecimal::zero();
        $lines = 0;

        foreach ($rows as $row) {
            $values = $row->values();
            $amount = $amount->plus((string) $values['amount']);
            $lines += (int) $values['lines'];
            $base = $values['base'] === '' ? $base : $base->plus((string) $values['base']);
        }

        return new ReportTotals([
            'period' => null,
            'tax' => null,
            'registration' => null,
            'lines' => $lines,
            'base' => Money::format($base),
            'amount' => Money::format($amount),
        ]);
    }

    /**
     * @return Builder<FolioLine>
     */
    private function taxLines(Property $property, ReportFilters $filters): Builder
    {
        return FolioLine::query()
            ->join('folios', 'folios.id', '=', 'folio_lines.folio_id')
            ->where('folios.property_id', $property->id)
            ->where('folio_lines.property_id', $property->id)
            ->where('folio_lines.kind', TransactionKind::Tax->value)
            ->whereBetween('folio_lines.posting_date', [$filters->from, $filters->to]);
    }
}
