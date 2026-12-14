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
use App\Enums\Reports\ReportKey;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The folios in credit on one date: an advance for a stay not yet arrived, an overpaid in-house folio, or a departed
 * guest owed a refund. `held` is the credit and `deposit` the security deposit still held, net of its refunds. Status
 * is today's status.
 */
final class DepositLiabilityReport extends AbstractReport implements HasNote, HasTotals
{
    public function __construct(
        private FolioReportRows $folioRows,
        private PropertyBusinessDate $businessDate,
    ) {}

    public function key(): ReportKey
    {
        return ReportKey::DepositLiability;
    }

    public function label(): string
    {
        return __('Deposit liability');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Finance;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Landscape;
    }

    public function maxRangeDays(): ?int
    {
        return null;
    }

    public function defaultSort(): string
    {
        return 'arrival';
    }

    /**
     * @return list<ReportColumn>
     */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('folio', __('Folio'), ColumnAlign::Left),
            new ReportColumn('reservation', __('Reservation'), ColumnAlign::Left),
            new ReportColumn('payer', __('Guest / payer'), ColumnAlign::Left),
            new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left),
            new ReportColumn('departure', __('Departure'), ColumnAlign::Left),
            new ReportColumn('status', __('Status'), ColumnAlign::Left),
            new ReportColumn('received', __('Received'), ColumnAlign::Right, money: true),
            new ReportColumn('refunded', __('Refunded'), ColumnAlign::Right, money: true),
            new ReportColumn('charged', __('Charged'), ColumnAlign::Right, money: true),
            new ReportColumn('deposit', __('Security deposit'), ColumnAlign::Right, money: true),
            new ReportColumn('held', __('Held'), ColumnAlign::Right, money: true),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys  Folio ids.
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        return array_map(static function (array $entry): ArrayReportRow {
            $held = BigDecimal::of($entry['figures']['balance'])->negated();

            return new ArrayReportRow($entry['folio_id'], [
                'folio' => $entry['folio'],
                'reservation' => $entry['reservation'],
                'payer' => $entry['payer'],
                'arrival' => $entry['arrival'] === null ? '' : CarbonImmutable::parse($entry['arrival'])->format('j M Y'),
                'departure' => $entry['departure'] === null ? '' : CarbonImmutable::parse($entry['departure'])->format('j M Y'),
                'status' => $entry['status'],
                'received' => Money::display($entry['figures']['received']),
                'refunded' => Money::display($entry['figures']['refunded']),
                'charged' => Money::display($entry['figures']['charges']),
                'deposit' => Money::display($entry['figures']['security_deposit']),
                'held' => Money::display((string) $held),
            ], [
                'folio' => $entry['folio'],
                'reservation' => $entry['reservation'],
                'payer' => $entry['payer'],
                'arrival' => $entry['arrival'] ?? '',
                'departure' => $entry['departure'] ?? '',
                'status' => $entry['status'],
                'received' => (float) $entry['figures']['received'],
                'refunded' => (float) $entry['figures']['refunded'],
                'charged' => (float) $entry['figures']['charges'],
                'deposit' => (float) $entry['figures']['security_deposit'],
                'held' => (float) (string) $held,
            ]);
        }, $this->folioRows->entries($property, $filters, false, $rowKeys));
    }

    public function note(Property $property, ReportFilters $filters): ?string
    {
        return $filters->from === $this->businessDate->date($property)->toDateString()
            ? null
            : (string) __('Status is as of today; the money is exact for the date.');
    }

    /**
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $sum = static fn (string $key): string => Money::format(array_reduce(
            $rows,
            static fn (BigDecimal $sum, ReportRow $row): BigDecimal => $sum->plus((string) $row->values()[$key]),
            BigDecimal::zero(),
        ));

        return new ReportTotals([
            'folio' => null,
            'reservation' => null,
            'payer' => null,
            'arrival' => null,
            'departure' => null,
            'status' => null,
            'received' => $sum('received'),
            'refunded' => $sum('refunded'),
            'charged' => $sum('charged'),
            'deposit' => $sum('deposit'),
            'held' => $sum('held'),
        ]);
    }
}
