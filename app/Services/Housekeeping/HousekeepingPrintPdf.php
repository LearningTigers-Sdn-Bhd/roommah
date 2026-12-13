<?php

declare(strict_types=1);

namespace App\Services\Housekeeping;

use App\Models\Property\Property;
use App\Models\User;
use App\Support\SafePdfFactory;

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

    public function render(Property $property, User $viewer): string
    {
        $board = $this->boardBuilder->build($property, $viewer);

        return $this->pdfFactory->fromView('pdf.housekeeping-board', [
            'propertyName' => $property->name,
            'date' => $board['date'],
            'counts' => $board['counts'],
            'rooms' => $board['rooms'],
        ], 'a4', 'landscape')->output();
    }
}
