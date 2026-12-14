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
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Support\SafePdfFactory;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public manifest fields and file formats. Operational IDs stay on the board, never in a manifest.
 *
 * @phpstan-import-type Group from BoatBoard
 * @phpstan-import-type Crew from BoatBoard
 */
final class BoatManifest
{
    public function __construct(private readonly ReportSpreadsheet $spreadsheet, private readonly SafePdfFactory $pdf) {}

    /** @param list<Group> $groups */
    public function response(Property $property, string $date, string $direction, string $format, array $groups): Response
    {
        $totals = new ReportTotals($this->totals($groups));

        if ($format === 'json') {
            return response()->json([
                'date' => $date,
                'direction' => $direction,
                'groups' => array_map($this->publicGroup(...), $groups),
                'totals' => $totals->figures,
            ]);
        }

        $layout = $this->layout();
        $filename = 'boat-manifest-'.$date.'.'.$format;
        $rows = $this->fileRows($groups, $format === 'pdf');

        if ($format === 'pdf') {
            return $this->pdf->fromView('pdf.report', [
                'propertyName' => $property->name,
                'title' => __('Boat manifest'),
                'dates' => CarbonImmutable::parse($date)->format('j M Y'),
                'currency' => null,
                'columns' => $layout->visibleColumns(),
                'rows' => $rows,
                'totals' => $totals->cellsFor($layout->visibleColumns()),
            ], 'a4', $layout->orientation->value)->stream($filename);
        }

        return $this->spreadsheet->download($layout, $rows, SpreadsheetFormat::from($format), $totals, null, $filename);
    }

    private function layout(): ReportLayoutData
    {
        $columns = [];
        foreach ([
            'departure' => __('Departure'), 'room' => __('Room'), 'guest' => __('Lead guest'),
            'source' => __('Booking source'), 'phone' => __('Phone'), 'adults' => __('Adults'),
            'children' => __('Children'), 'total' => __('Total'), 'boat' => __('Boat'), 'crew' => __('Crew'),
            'tick' => __('Tick'), 'note' => __('Note'),
        ] as $key => $label) {
            $align = in_array($key, ['adults', 'children', 'total'], true) ? ColumnAlign::Right : ColumnAlign::Left;
            $columns[] = new ReportLayoutColumnData($key, $label, $align, true, $align);
        }

        return new ReportLayoutData(PageOrientation::Landscape, $columns);
    }

    /**
     * @param  list<Group>  $groups
     * @return array{adults: int, children: int, total: int}
     */
    private function totals(array $groups): array
    {
        $adults = $children = 0;
        foreach ($groups as $group) {
            foreach ($group['rows'] as $row) {
                $adults += $row['adults'];
                $children += $row['children'];
            }
        }

        return ['adults' => $adults, 'children' => $children, 'total' => $adults + $children];
    }

    /**
     * @param  Group  $group
     * @return array<string, mixed>
     */
    private function publicGroup(array $group): array
    {
        $public = array_intersect_key($group, array_flip([
            'kind', 'title', 'taken', 'boarded', 'direction', 'leavesAt', 'arrivesAt', 'pickupPoint',
            'timeChanged', 'seats', 'boat', 'isMain', 'isExtra',
        ]));
        if (isset($group['crew'])) {
            $public['crew'] = array_map($this->publicCrew(...), $group['crew']);
        }

        $passengerFields = array_flip(['direction', 'time', 'room', 'leadGuest', 'phone', 'source', 'adults', 'children', 'total', 'boarded', 'note']);
        $public['rows'] = array_map(static fn (array $row): array => array_intersect_key($row, $passengerFields), $group['rows']);

        if (isset($group['jobs'])) {
            $public['jobs'] = array_map(fn (array $job): array => array_intersect_key($job, array_flip(['time', 'jobType', 'title', 'boat', 'note', 'done']))
                + ['crew' => array_map($this->publicCrew(...), $job['crew'])], $group['jobs']);
        }

        return $public;
    }

    /**
     * @param  Crew  $crew
     * @return array{name: string, inCharge: bool}
     */
    private function publicCrew(array $crew): array
    {
        return ['name' => $crew['name'], 'inCharge' => $crew['inCharge']];
    }

    /**
     * @param  list<Group>  $groups
     * @return iterable<ArrayReportRow>
     */
    private function fileRows(array $groups, bool $print): iterable
    {
        $position = 0;
        foreach ($groups as $group) {
            $sailing = $group['kind'] === 'sailing';
            $departure = $group['title'];
            $boat = $group['boat'] ?? '';
            $crew = $this->crewLabel($group['crew'] ?? []);

            if ($sailing) {
                assert(isset($group['leavesAt'], $group['timeChanged']));
                $departure .= ' · '.$group['leavesAt'];
                $departure .= ($group['pickupPoint'] ?? null) === null ? '' : ' '.$group['pickupPoint'];
                $departure .= ($group['arrivesAt'] ?? null) === null ? '' : ' → '.$group['arrivesAt'];
                $departure .= $group['timeChanged'] ? ' ('.__('changed').')' : '';
            }

            if ($print && $group['rows'] === [] && ($group['jobs'] ?? []) === []) {
                yield $this->fileRow(++$position, ['departure' => $departure, 'boat' => $boat, 'crew' => $crew]);
            }

            foreach ($group['rows'] as $row) {
                $direction = TransportDirection::from($row['direction'])->label(TransportMode::Boat);
                yield $this->fileRow(++$position, [
                    'departure' => $sailing ? $departure : "{$departure} · {$direction} {$row['time']}",
                    'room' => $row['room'], 'guest' => $row['leadGuest'] ?? '', 'source' => $row['source'], 'phone' => $row['phone'] ?? '',
                    'adults' => $row['adults'], 'children' => $row['children'], 'total' => $row['total'],
                    'boat' => in_array($group['kind'], ['own', 'charter'], true) ? $group['title'] : $boat, 'crew' => $crew,
                    'tick' => $row['boarded'] ? __('Yes') : '', 'note' => $row['note'] ?? '',
                ]);
            }

            foreach ($group['jobs'] ?? [] as $job) {
                yield $this->fileRow(++$position, [
                    'departure' => __('Boat job').' · '.$job['time'], 'guest' => $job['title'], 'boat' => $job['boat'] ?? '',
                    'crew' => $this->crewLabel($job['crew']), 'tick' => $job['done'] ? __('Yes') : '', 'note' => $job['note'] ?? '',
                ]);
            }

            if ($print && $sailing) {
                $subtotal = $group['taken'];
                $label = isset($group['seats']) ? __(':taken / :seats seats', ['taken' => $subtotal, 'seats' => $group['seats']]) : __(':taken passengers', ['taken' => $subtotal]);
                yield $this->fileRow(++$position, ['departure' => $label]);
            }
        }
    }

    /** @param list<Crew> $crew */
    private function crewLabel(array $crew): string
    {
        return implode(', ', array_map(static fn (array $member): string => $member['name'].($member['inCharge'] ? ' ('.__('in charge').')' : ''), $crew));
    }

    /** @param array<string, int|string> $values */
    private function fileRow(int $key, array $values): ArrayReportRow
    {
        return new ArrayReportRow($key, array_map(strval(...), $values), $values);
    }
}
