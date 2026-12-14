<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportLayoutColumnData;
use App\Data\Reports\ReportLayoutData;
use App\Data\Reports\ReportTotals;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\SpreadsheetFormat;
use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Support\SafePdfFactory;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/** @phpstan-import-type Transfer from TransferBoardRows */
final class TransferManifest
{
    public function __construct(private readonly ReportSpreadsheet $spreadsheet, private readonly SafePdfFactory $pdf) {}

    /** @param list<Transfer> $rows */
    public function response(Property $property, string $date, string $format, array $rows): Response
    {
        $figures = ['adults' => 0, 'children' => 0, 'total' => 0, 'bags' => 0];
        foreach ($rows as $row) {
            foreach ($figures as $key => $value) {
                $figures[$key] = $value + ($row[$key] ?? 0);
            }
        }

        if ($format === 'json') {
            return response()->json(['date' => $date, 'groups' => $this->groups($rows), 'totals' => $figures]);
        }

        $layout = $this->layout();
        $totals = new ReportTotals($figures);
        $filename = "transfer-manifest-{$date}.{$format}";
        if ($format === 'pdf') {
            $columns = $layout->visibleColumns();

            return $this->pdf->fromView('pdf.report', [
                'propertyName' => $property->name,
                'title' => __('Transfer manifest'),
                'dates' => CarbonImmutable::parse($date)->format('j M Y'),
                'currency' => null,
                'columns' => $columns,
                'rows' => $this->printRows($rows),
                'totals' => $totals->cellsFor($columns),
            ], 'a4', $layout->orientation->value)->stream($filename);
        }

        return $this->spreadsheet->download($layout, $this->fileRows($rows), SpreadsheetFormat::from($format), $totals, null, $filename);
    }

    /**
     * One section per vehicle and driver, ordered by first pick-up. Neither set goes last.
     *
     * @param  list<Transfer>  $rows
     * @return list<array{title: string, vehicle: ?string, driver: ?string, transfers: int, total: int, rows: list<array<string, int|string|null>>}>
     */
    private function groups(array $rows): array
    {
        $groups = [];
        $unassigned = 'none';
        foreach ($rows as $row) {
            $key = $row['vehicle'] === null && $row['driver'] === null
                ? $unassigned
                : ($row['vehicle']['id'] ?? '').':'.($row['driver']['id'] ?? '');
            $values = $this->values($row);
            $groups[$key] ??= [
                'title' => $key === $unassigned ? __('Vehicle and driver not set')
                    : ($values['vehicle'] ?? __('Vehicle not set')).' · '.($values['driver'] ?? __('Driver not set')),
                'vehicle' => $values['vehicle'], 'driver' => $values['driver'], 'transfers' => 0, 'total' => 0, 'rows' => [],
            ];
            $groups[$key]['rows'][] = $values;
            $groups[$key]['transfers']++;
            $groups[$key]['total'] += $row['total'];
        }

        if (isset($groups[$unassigned])) {
            $last = $groups[$unassigned];
            unset($groups[$unassigned]);
            $groups[$unassigned] = $last;
        }

        return array_values($groups);
    }

    /**
     * @param  list<Transfer>  $rows
     * @return iterable<ArrayReportRow>
     */
    private function printRows(array $rows): iterable
    {
        $position = 0;
        foreach ($this->groups($rows) as $group) {
            yield new ArrayReportRow(++$position, ['route' => $group['title']], []);
            foreach ($group['rows'] as $row) {
                yield new ArrayReportRow(++$position, array_map(static fn (int|string|null $value): string => (string) $value, $row), []);
            }
            yield new ArrayReportRow(++$position, [
                'route' => trans_choice('{1} :count transfer|[2,*] :count transfers', $group['transfers']),
                'total' => (string) $group['total'],
            ], []);
        }
    }

    private function layout(): ReportLayoutData
    {
        $columns = [];
        foreach ([
            'pickup' => __('Pick-up'), 'direction' => __('Direction'), 'part' => __('Part'), 'route' => __('Route'),
            'place' => __('Place'), 'handover' => __('Handover'), 'room' => __('Room'), 'leadGuest' => __('Lead guest'),
            'phone' => __('Phone'), 'party' => __('Guests'), 'adults' => __('Adults'), 'children' => __('Children'),
            'total' => __('Pax'), 'bags' => __('Bags'), 'flight' => __('Flight'), 'chargeType' => __('Type'),
            'vehicle' => __('Vehicle'), 'driver' => __('Driver'), 'reservation' => __('Reservation no.'), 'note' => __('Note'),
        ] as $key => $label) {
            $align = in_array($key, ['adults', 'children', 'total', 'bags'], true) ? ColumnAlign::Right : ColumnAlign::Left;
            $columns[] = new ReportLayoutColumnData($key, $label, $align, true, $align);
        }

        return new ReportLayoutData(PageOrientation::Landscape, $columns);
    }

    /**
     * @param  list<Transfer>  $rows
     * @return iterable<ArrayReportRow>
     */
    private function fileRows(array $rows): iterable
    {
        foreach ($rows as $row) {
            $values = array_filter($this->values($row), static fn (int|string|null $value): bool => $value !== null);
            yield new ArrayReportRow($row['legId'], [], $values);
        }
    }

    /**
     * @param  Transfer  $row
     * @return array{pickup: string, direction: string, part: ?string, route: ?string, place: ?string, handover: ?string, room: string, leadGuest: ?string, phone: ?string, party: ?string, adults: int, children: int, total: int, bags: ?int, flight: ?string, chargeType: string, vehicle: ?string, driver: ?string, reservation: string, note: ?string}
     */
    private function values(array $row): array
    {
        $vehicle = $row['vehicle'];
        $driver = $row['driver'];

        return [
            'pickup' => $row['pickupTime'], 'direction' => TransportDirection::from($row['direction'])->label(TransportMode::Road),
            'part' => $row['partCount'] > 1 ? (string) __(':part of :count', ['part' => $row['part'], 'count' => $row['partCount']]) : null,
            'route' => $row['routeName'], 'place' => $row['place'], 'handover' => $row['handoverNote'], 'room' => $row['room'],
            'leadGuest' => $row['leadGuest'], 'phone' => $row['phone'], 'party' => $row['party'], 'adults' => $row['adults'],
            'children' => $row['children'], 'total' => $row['total'], 'bags' => $row['bags'], 'flight' => $row['flightNumber'],
            'chargeType' => TransportChargeType::from($row['chargeType'])->label(TransportMode::Road),
            'vehicle' => $vehicle === null ? null : $vehicle['name'].($vehicle['registration'] === null ? '' : ' · '.$vehicle['registration']),
            'driver' => $driver === null ? null : $driver['name'].($driver['worksFor'] === null ? '' : ' ('.$driver['worksFor'].')'),
            'reservation' => $row['reservation'], 'note' => $row['note'],
        ];
    }
}
