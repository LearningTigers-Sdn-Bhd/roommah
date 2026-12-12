<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Reservations\ReservationListFiltersData;
use App\Data\Reservations\ReservationListItemData;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Support\SpreadsheetCell;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exports filtered reservations as a formula-safe CSV (SEC-04) sharing the list query and money definitions.
 */
final class ReservationCsvExporter
{
    public const int MAX_DAYS = 366;

    public function __construct(private ReservationListQuery $listQuery) {}

    public function validateRange(ReservationListFiltersData $filters): void
    {
        if ($filters->stayMode === ReservationListFilters::STAY_ALL || ($filters->from === null && $filters->to === null)) {
            throw ActionRefused::because(
                'Pick a date range before exporting reservations. Exporting all dates is not allowed.',
                'export_all_dates_refused',
            );
        }

        if ($filters->from !== null && $filters->to !== null) {
            $days = CarbonImmutable::parse($filters->from)->diffInDays(CarbonImmutable::parse($filters->to)) + 1;

            if ($days > self::MAX_DAYS) {
                throw ActionRefused::because(
                    'Export date range cannot exceed 366 days. Narrow the date range and try again.',
                    'export_range_too_large',
                );
            }
        }
    }

    public function download(Property $property, ReservationListFiltersData $filters, bool $canViewGuests): StreamedResponse
    {
        $this->validateRange($filters);
        $rows = $this->listQuery->all($property, $filters, $canViewGuests);
        $filename = sprintf('reservations-%s-%s.csv', strtolower($property->code), now()->format('Ymd-His'));

        return response()->streamDownload(static function () use ($rows, $canViewGuests): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fputcsv($out, [
                'Reference',
                'Short Code',
                'Status',
                'Group',
                'Booker',
                'Arrival',
                'Departure',
                'Units',
                'Source',
                'Company',
                'Room Total',
                'Charged',
                'Paid',
                'Billed',
                'Balance',
                'Dietary Remark',
            ]);

            foreach ($rows as $reservation) {
                $item = ReservationListItemData::fromModel($reservation, $canViewGuests);
                fputcsv($out, [
                    SpreadsheetCell::safe($item->reference),
                    SpreadsheetCell::safe($item->shortCode),
                    SpreadsheetCell::safe($item->status),
                    SpreadsheetCell::safe($item->groupName),
                    SpreadsheetCell::safe($item->bookerName),
                    SpreadsheetCell::safe($item->firstArrival),
                    SpreadsheetCell::safe($item->lastDeparture),
                    (string) $item->unitCount,
                    SpreadsheetCell::safe($item->bookingSourceName),
                    SpreadsheetCell::safe($item->companyName),
                    $item->roomTotal,
                    $item->charged,
                    $item->paid,
                    $item->billed,
                    $item->balance,
                    SpreadsheetCell::safe($item->remarks['dietary'] ?? null),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
