<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Enums\Reports\ReportKey;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Property\Property;

final class TransferManifestReport extends ExtrasReport
{
    public function __construct(private TransferBoardRows $source) {}

    public function key(): ReportKey
    {
        return ReportKey::TransferManifest;
    }

    public function label(): string
    {
        return __('Transfer manifest');
    }

    public function available(Property $property): bool
    {
        return Transportation::allows($property, TransportMode::Road);
    }

    protected function headings(): array
    {
        return ['date' => __('Date'), 'time' => __('Time'), 'direction' => __('Direction'), 'route' => __('Route'), 'place' => __('Place'), 'part' => __('Part'), 'vehicle' => __('Vehicle'), 'driver' => __('Driver'), 'room' => __('Room'), 'reservation' => __('Reservation'), 'adults' => __('Adults'), 'children' => __('Children'), 'total' => __('Total')];
    }

    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $rows = [];
        foreach ($this->source->forDate($property, $filters->from, false, manifest: true) as $row) {
            $rows[$row['legId']] = ['date' => $filters->from, 'time' => $row['pickupTime'], 'direction' => $row['direction'],
                'route' => $row['routeName'] ?? '', 'place' => $row['place'] ?? '', 'part' => $row['part'].'/'.$row['partCount'],
                'vehicle' => $row['vehicle']['name'] ?? '', 'driver' => $row['driver']['name'] ?? '', 'room' => $row['room'], 'reservation' => $row['reservation'],
                'adults' => $row['adults'], 'children' => $row['children'], 'total' => $row['total']];
        }

        return $this->selected($rows, $rowKeys);
    }
}
