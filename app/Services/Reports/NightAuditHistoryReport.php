<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Catalogues\SystemTransactionCode as Code;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportKey;
use App\Models\NightAudit\NightAudit;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One row for each night audit run whose business date is in the range: its status, trigger, who ran it, its times,
 * its exceptions, and the date's occupancy and room revenue. Occupancy reads the `daily_statistics` snapshot and room
 * revenue the ledger, like Occupancy. Both show only for a Completed run: any other run has not closed its date.
 */
final class NightAuditHistoryReport extends AbstractReport implements HasTotals
{
    public function __construct(private RevenueLedger $ledger) {}

    public function key(): ReportKey
    {
        return ReportKey::NightAuditHistory;
    }

    public function label(): string
    {
        return __('Night audit history');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Audit;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Landscape;
    }

    public function maxRangeDays(): int
    {
        return 366;
    }

    public function defaultSort(): string
    {
        return 'date';
    }

    /** @return list<ReportColumn> */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('date', __('Business date'), ColumnAlign::Left),
            new ReportColumn('status', __('Status'), ColumnAlign::Left),
            new ReportColumn('trigger', __('Trigger'), ColumnAlign::Left),
            new ReportColumn('attempt', __('Attempt'), ColumnAlign::Right, defaultVisible: false),
            new ReportColumn('run_by', __('Run by'), ColumnAlign::Left),
            new ReportColumn('started', __('Started'), ColumnAlign::Left),
            new ReportColumn('completed', __('Completed'), ColumnAlign::Left),
            new ReportColumn('forced', __('Forced'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('exceptions_open', __('Open exceptions'), ColumnAlign::Right),
            new ReportColumn('exceptions_total', __('All exceptions'), ColumnAlign::Right),
            new ReportColumn('occupancy', __('Occupancy %'), ColumnAlign::Right),
            new ReportColumn('revenue', __('Room revenue'), ColumnAlign::Right, money: true),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys  Night audit ids.
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $audits = NightAudit::query()
            ->where('night_audits.property_id', $property->id)
            ->join('business_dates', 'business_dates.id', '=', 'night_audits.business_date_id')
            ->whereBetween('business_dates.date', [$filters->from, $filters->to])
            ->select('night_audits.*', 'business_dates.date as audit_date')
            ->with('runBy:id,name')
            ->withCount(['exceptions', 'exceptions as open_exceptions_count' => static fn (Builder $query) => $query->whereNull('resolved_at')])
            ->orderBy('business_dates.date')
            ->orderBy('night_audits.attempt')
            ->get();

        if ($rowKeys !== null) {
            $wanted = array_map(strval(...), $rowKeys);
            $audits = $audits->filter(static fn (NightAudit $audit): bool => in_array((string) $audit->id, $wanted, true));
        }

        if ($audits->isEmpty()) {
            return [];
        }

        $occupancy = DB::table('daily_statistics')
            ->where('property_id', $property->id)
            ->whereBetween('business_date', [$filters->from, $filters->to])
            ->get(['business_date', 'rooms_available', 'beds_available', 'rooms_sold', 'beds_sold'])
            ->mapWithKeys(static fn (object $day): array => [substr((string) $day->business_date, 0, 10) => Money::percent(
                (int) $day->rooms_sold + (int) $day->beds_sold,
                (int) $day->rooms_available + (int) $day->beds_available,
            )]);
        $revenue = $this->ledger->codeRevenueBetween($property, Code::RoomRevenue, CarbonImmutable::parse($filters->from), CarbonImmutable::parse($filters->to));
        $timeZone = (string) ($property->loadMissing('settings')->settings->time_zone ?? config('app.timezone'));

        return array_values($audits->map(function (NightAudit $audit) use ($occupancy, $revenue, $timeZone): ArrayReportRow {
            $date = substr((string) $audit->getAttribute('audit_date'), 0, 10);
            $completed = $audit->status === AuditStatus::Completed;
            $values = [
                'date' => $date,
                'status' => Str::headline($audit->status->value),
                'trigger' => Str::headline($audit->trigger->value),
                'attempt' => $audit->attempt,
                'run_by' => (string) ($audit->runBy->name ?? ''),
                'started' => $audit->started_at->setTimezone($timeZone)->format('Y-m-d H:i'),
                'completed' => (string) $audit->completed_at?->setTimezone($timeZone)->format('Y-m-d H:i'),
                'forced' => $audit->forced ? $this->yes() : $this->no(),
                'exceptions_open' => (int) $audit->getAttribute('open_exceptions_count'),
                'exceptions_total' => (int) $audit->getAttribute('exceptions_count'),
                'occupancy' => $completed ? ($occupancy[$date] ?? '') : '',
                'revenue' => $completed ? Money::format($revenue[$date] ?? '0') : '',
            ];
            $cells = array_map(static fn (int|string $value): string => (string) $value, $values);
            $cells['date'] = CarbonImmutable::parse($date)->format('j M Y');

            // Not a column: the page links a completed date to its packet PDF.
            if ($completed) {
                $cells['packet_date'] = $date;
            }

            return new ArrayReportRow($audit->id, $cells, $values);
        })->all());
    }

    private function yes(): string
    {
        return __('Yes');
    }

    private function no(): string
    {
        return __('No');
    }

    /** @param list<ReportRow> $rows */
    public function totals(array $rows): ReportTotals
    {
        $sum = static fn (string $key): int => array_sum(array_map(static fn (ReportRow $row): int => (int) $row->values()[$key], $rows));

        return new ReportTotals([
            'date' => null,
            'status' => null,
            'trigger' => null,
            'attempt' => null,
            'run_by' => null,
            'started' => null,
            'completed' => null,
            'forced' => null,
            'exceptions_open' => $sum('exceptions_open'),
            'exceptions_total' => $sum('exceptions_total'),
            'occupancy' => null,
            'revenue' => null,
        ]);
    }
}
