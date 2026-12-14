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
 * The folios that owe on one date: a balance above 0 on the date, from the immutable ledger. A folio settled to the
 * city ledger is at 0 and is not listed. Status is today's status, not the status on the date, because the bookings are
 * not kept by date; the note says so when the date is not the business date.
 */
final class OutstandingBalanceReport extends AbstractReport implements HasNote, HasTotals
{
    public function __construct(
        private FolioReportRows $folioRows,
        private PropertyBusinessDate $businessDate,
    ) {}

    public function key(): ReportKey
    {
        return ReportKey::OutstandingBalance;
    }

    public function label(): string
    {
        return __('Outstanding balance');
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
        return '-days';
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
            new ReportColumn('charges', __('Charges'), ColumnAlign::Right, money: true),
            new ReportColumn('payments', __('Payments'), ColumnAlign::Right, money: true),
            new ReportColumn('balance', __('Balance'), ColumnAlign::Right, money: true),
            new ReportColumn('days', __('Days since departure'), ColumnAlign::Right),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys  Folio ids.
     * @return list<ReportRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        return array_map(static function (array $entry): ArrayReportRow {
            $payments = BigDecimal::of($entry['figures']['received'])->minus($entry['figures']['refunded'])->negated();

            return new ArrayReportRow($entry['folio_id'], [
                'folio' => $entry['folio'],
                'reservation' => $entry['reservation'],
                'payer' => $entry['payer'],
                'arrival' => $entry['arrival'] === null ? '' : CarbonImmutable::parse($entry['arrival'])->format('j M Y'),
                'departure' => $entry['departure'] === null ? '' : CarbonImmutable::parse($entry['departure'])->format('j M Y'),
                'status' => $entry['status'],
                'charges' => Money::display($entry['figures']['charges']),
                'payments' => Money::display((string) $payments),
                'balance' => Money::display($entry['figures']['balance']),
                'days' => $entry['days'] === null ? '' : (string) $entry['days'],
            ], [
                'folio' => $entry['folio'],
                'reservation' => $entry['reservation'],
                'payer' => $entry['payer'],
                'arrival' => $entry['arrival'] ?? '',
                'departure' => $entry['departure'] ?? '',
                'status' => $entry['status'],
                'charges' => (float) $entry['figures']['charges'],
                'payments' => (float) (string) $payments,
                'balance' => (float) $entry['figures']['balance'],
                'days' => $entry['days'] ?? '',
            ]);
        }, $this->folioRows->entries($property, $filters, true, $rowKeys));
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
        $charges = $payments = $balance = BigDecimal::zero();

        foreach ($rows as $row) {
            $charges = $charges->plus((string) $row->values()['charges']);
            $payments = $payments->plus((string) $row->values()['payments']);
            $balance = $balance->plus((string) $row->values()['balance']);
        }

        return new ReportTotals([
            'folio' => null,
            'reservation' => null,
            'payer' => null,
            'arrival' => null,
            'departure' => null,
            'status' => null,
            'charges' => Money::format($charges),
            'payments' => Money::format($payments),
            'balance' => Money::format($balance),
            'days' => null,
        ]);
    }
}
