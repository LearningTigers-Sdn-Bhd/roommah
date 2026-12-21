<?php

declare(strict_types=1);

namespace App\Services\Housekeeping;

use App\Models\Property\Property;
use App\Models\User;
use App\Support\SafePdfFactory;
use Carbon\CarbonImmutable;

/**
 * Generates the printable housekeeping task sheet PDF via SafePdfFactory.
 * Privacy guarantee: only operational room/cleaning columns; no rates, folios, or guest contacts.
 */
final class HousekeepingPrintPdf
{
    public function __construct(
        private HousekeepingBoardBuilder $boardBuilder,
        private SafePdfFactory $pdfFactory,
    ) {}

    /**
     * @param  list<int>  $roomIds  Empty means every room.
     */
    public function render(Property $property, User $viewer, array $roomIds = []): string
    {
        $board = $this->boardBuilder->build($property, $viewer, $roomIds);

        $zone = $property->settings()->firstOrFail()->time_zone;
        foreach ($board['rooms'] as $index => $room) {
            foreach ($room['cleanings'] as $key => $cleaning) {
                foreach (['started_at', 'finished_at'] as $field) {
                    if (isset($cleaning[$field])) {
                        $board['rooms'][$index]['cleanings'][$key][$field] = CarbonImmutable::parse($cleaning[$field])->setTimezone($zone)->format('H:i');
                    }
                }
            }
        }

        return $this->pdfFactory->fromView('pdf.housekeeping-board', [
            'propertyName' => $property->name,
            'date' => $board['date'],
            'counts' => $board['counts'],
            'rooms' => $board['rooms'],
        ], 'a4', 'landscape')->output();
    }
}
