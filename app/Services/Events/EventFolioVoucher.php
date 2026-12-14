<?php

declare(strict_types=1);

namespace App\Services\Events;

use App\Data\Folio\FolioRowData;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\PrintSetting;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;

/** The data of a voucher for chosen live charge, discount and tax lines of an event folio. */
final class EventFolioVoucher
{
    /**
     * @param  list<int>  $lineIds
     * @return array{propertyName: string, reference: string, folioNumber: string, currency: string, rows: list<FolioRowData>, total: string, print: PrintSetting}
     */
    public function build(Property $property, Event $event, Folio $folio, array $lineIds): array
    {
        $lines = FolioLine::query()
            ->where('property_id', $property->id)
            ->where('folio_id', $folio->id)
            ->whereIn('id', $lineIds)
            ->orderBy('service_date')
            ->orderBy('id')
            ->get();
        abort_unless($lines->count() === count($lineIds), 404);

        $reversed = FolioLine::query()
            ->where('property_id', $property->id)
            ->where('folio_id', $folio->id)
            ->whereNotNull('reversal_of_id')
            ->pluck('reversal_of_id')
            ->all();
        $rows = [];
        $total = BigDecimal::zero();

        foreach ($lines as $line) {
            abort_if($line->kind === TransactionKind::Payment || $line->reversal_of_id !== null || in_array($line->id, $reversed, true), 422, 'Select live charges, discounts, or taxes.');
            $rows[] = new FolioRowData(
                key: 'line:'.$line->id,
                state: 'posted',
                date: $line->service_date->toDateString(),
                description: $line->description,
                level: 0,
                unit: null,
                amount: (string) $line->amount,
                lineId: $line->id,
                kind: $line->kind->value,
                printable: true,
                postedDate: $line->service_date->lt($line->posting_date) ? $line->posting_date->toDateString() : null,
            );
            $total = $total->plus((string) $line->amount);
        }

        $property->loadMissing('settings');

        return [
            'propertyName' => $property->name,
            'reference' => $event->number,
            'folioNumber' => $folio->number,
            'currency' => $property->settings->currency ?? '',
            'rows' => $rows,
            'total' => (string) $total->toScale(2),
            'print' => PrintSetting::forProperty($property),
        ];
    }
}
