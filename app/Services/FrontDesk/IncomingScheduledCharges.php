<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Enums\Reservations\UnitStatus;
use App\Models\Folio\Folio;
use App\Models\Reservations\ReservationUnit;
use App\Services\Reservations\ScheduledFolioRows;
use Carbon\CarbonImmutable;

/**
 * Finds other live units (Confirmed/CheckedIn) whose unposted scheduled rows route into a given folio.
 */
final class IncomingScheduledCharges
{
    public function __construct(private ScheduledFolioRows $scheduledFolioRows) {}

    /**
     * @return list<string>
     */
    public function for(Folio $folio, ?int $excludeUnitId = null): array
    {
        $property = $folio->property()->with('settings')->firstOrFail();
        $reservation = $folio->reservation()->with('booker')->firstOrFail();
        $projection = $this->scheduledFolioRows->forReservation($property, $reservation);

        $liveUnitIds = $reservation->units()
            ->whereIn('status', [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value])
            ->when($excludeUnitId !== null, static fn ($q) => $q->where('id', '!=', $excludeUnitId))
            ->pluck('id')
            ->map(intval(...))
            ->all();

        if ($liveUnitIds === []) {
            return [];
        }

        $datesByUnit = [];

        foreach ($projection->blocks as $block) {
            if ($block['target'] !== $folio->id || ! in_array($block['unit'], $liveUnitIds, true)) {
                continue;
            }

            $datesByUnit[$block['unit']][] = $block['date'];
        }

        if ($datesByUnit === []) {
            return [];
        }

        $names = $this->unitNames($property->id, array_keys($datesByUnit));
        $result = [];

        foreach ($datesByUnit as $unitId => $dates) {
            sort($dates);
            $unique = array_values(array_unique($dates));
            $first = CarbonImmutable::parse($unique[0])->format('j M');
            $last = CarbonImmutable::parse($unique[count($unique) - 1])->format('j M');
            $range = $first === $last ? $first : $first.'–'.$last;
            $result[] = sprintf('%s (%s)', $names[$unitId] ?? 'Unit #'.$unitId, $range);
        }

        return $result;
    }

    /**
     * @param  list<int>  $unitIds
     * @return array<int, string>
     */
    public function unitNames(int $propertyId, array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        $units = ReservationUnit::query()
            ->where('property_id', $propertyId)
            ->whereIn('id', $unitIds)
            ->with([
                'roomType:id,name',
                'dayUse.room:id,number',
                'nights' => static fn ($q) => $q->orderBy('date')->with(['room:id,number', 'bed:id,label']),
            ])
            ->get();

        $names = [];

        foreach ($units as $unit) {
            $room = $unit->dayUse?->room->number;

            if ($room === null) {
                $night = $unit->nights->first(static fn ($n): bool => $n->room_id !== null || $n->bed_id !== null);
                $room = $night?->room !== null
                    ? (string) __('Room :number', ['number' => $night->room->number])
                    : ($night?->bed !== null ? $night->bed->label : $unit->roomType->name);
            } else {
                $room = (string) __('Room :number', ['number' => $room]);
            }

            $names[$unit->id] = $room;
        }

        return $names;
    }

    /**
     * @param  list<string>  $rooms
     */
    public static function message(array $rooms): string
    {
        if ($rooms === []) {
            return '';
        }

        $last = array_pop($rooms);
        $list = $rooms === [] ? (string) $last : implode(', ', $rooms).' and '.$last;

        return (string) __(':rooms still charge scheduled nights to this folio. Send them to another folio first.', ['rooms' => $list]);
    }
}
