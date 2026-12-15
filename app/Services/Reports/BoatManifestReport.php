<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Enums\Reports\ReportKey;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Property\Property;

final class BoatManifestReport extends ExtrasReport
{
    public function __construct(private BoatBoard $source) {}

    public function key(): ReportKey
    {
        return ReportKey::BoatManifest;
    }

    public function label(): string
    {
        return __('Boat manifest');
    }

    public function available(Property $property): bool
    {
        return Transportation::allows($property, TransportMode::Boat);
    }

    protected function headings(): array
    {
        return ['date' => __('Date'), 'direction' => __('Direction'), 'time' => __('Time'), 'route' => __('Route'), 'boat' => __('Boat'), 'room' => __('Room'), 'reservation' => __('Reservation'), 'adults' => __('Adults'), 'children' => __('Children'), 'total' => __('Total'), 'boarded' => __('Boarded')];
    }

    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $rows = [];
        $board = $this->source->forDate($property, $filters->from, 'both', false, manifest: true);
        foreach ($board['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $key = $row['direction'].':'.$row['unitId'].':'.($row['legId'] ?? 0);
                $rows[$key] = ['date' => $filters->from, 'direction' => $row['direction'], 'time' => $group['leavesAt'] ?? $row['time'],
                    'route' => $group['title'], 'boat' => $group['boat'] ?? '', 'room' => $row['room'], 'reservation' => $row['reservation'],
                    'adults' => $row['adults'], 'children' => $row['children'], 'total' => $row['total'], 'boarded' => $row['boarded'] ? __('Yes') : __('No')];
            }
        }

        return $this->selected($rows, $rowKeys);
    }
}
