<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Folio\FolioRowData;
use App\Models\Property\PrintSetting;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use Brick\Math\BigDecimal;

final class FolioVoucher
{
    public function __construct(
        private ReservationOverview $overview,
        private FolioStatement $statement,
    ) {}

    /**
     * @param  list<int|string>  $lines
     * @param  list<string>  $scheduled
     * @return array{propertyName: string, reference: string, folioNumber: string|null, currency: string, rows: list<FolioRowData>, total: string, print: PrintSetting}
     */
    public function build(Property $property, Reservation $reservation, string $key, array $lines, array $scheduled): array
    {
        $built = $this->overview->build($reservation, canViewGuests: false);
        $statement = $this->statement->build($property, $reservation, $built['units'], $key, ['printVoucher' => true], $built['projection']);
        $entry = $statement['folio'];
        abort_if($entry === null || $entry->key !== $key, 404);

        $lineKeys = array_map(static fn (int|string $id): string => 'line:'.(int) $id, $lines);
        $rows = [];
        $total = BigDecimal::zero();
        foreach ($entry->rows as $row) {
            $selected = $row->state === 'posted'
                ? $row->lineId !== null && in_array($row->key, $lineKeys, true)
                : $row->onFolio === null && in_array($row->key, $scheduled, true);

            if ($selected) {
                abort_unless($row->printable, 422, 'Select live charges, discounts, or taxes.');
                $rows[] = $row;
                $total = $total->plus($row->amount);
            }
        }

        abort_unless(count($rows) === count($lines) + count($scheduled), 404);

        $property->loadMissing('settings');

        return [
            'propertyName' => $property->name,
            'reference' => $reservation->reference,
            'folioNumber' => $entry->number,
            'currency' => $property->settings->currency ?? '',
            'rows' => $rows,
            'total' => (string) $total->toScale(2),
            'print' => PrintSetting::forProperty($property),
        ];
    }
}
