<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;

/**
 * The room or bed label of each reservation unit on one of its nights, in one query: the first night, the last night,
 * or a given date. A bed shows "101 · B2"; an unassigned night has no entry. Used by the unit reports so a long list
 * never runs a query per row.
 */
final class UnitRoomLabels
{
    public const string FIRST = 'first';

    public const string LAST = 'last';

    /**
     * @param  list<int>  $unitIds
     * @return array<int, string> By unit id.
     */
    public function forUnits(array $unitIds, string $mode = self::FIRST): array
    {
        if ($unitIds === []) {
            return [];
        }

        $nights = DB::table('unit_nights as n')
            ->leftJoin('rooms as r', 'r.id', '=', 'n.room_id')
            ->leftJoin('beds as b', 'b.id', '=', 'n.bed_id')
            ->leftJoin('rooms as br', 'br.id', '=', 'b.room_id')
            ->whereIn('n.reservation_unit_id', $unitIds)
            ->where(fn ($query) => $query->whereNotNull('n.room_id')->orWhereNotNull('n.bed_id'))
            ->select(['n.reservation_unit_id', 'n.date', 'r.number as room_number', 'b.label as bed_label', 'br.number as bed_room_number'])
            ->orderBy('n.reservation_unit_id')
            ->orderBy('n.date', $mode === self::LAST ? 'desc' : 'asc')
            ->get();

        $labels = [];

        foreach ($nights as $night) {
            $unitId = (int) $night->reservation_unit_id;

            if (isset($labels[$unitId])) {
                continue;
            }

            $labels[$unitId] = $night->bed_label !== null
                ? trim(($night->bed_room_number ?? '').' · '.$night->bed_label, ' ·')
                : (string) $night->room_number;
        }

        return $labels;
    }

    /**
     * The room or bed label of each unit on a specific date.
     *
     * @param  list<int>  $unitIds
     * @return array<int, string>
     */
    public function forUnitsOn(array $unitIds, string $date): array
    {
        if ($unitIds === []) {
            return [];
        }

        return DB::table('unit_nights as n')
            ->leftJoin('rooms as r', 'r.id', '=', 'n.room_id')
            ->leftJoin('beds as b', 'b.id', '=', 'n.bed_id')
            ->leftJoin('rooms as br', 'br.id', '=', 'b.room_id')
            ->whereIn('n.reservation_unit_id', $unitIds)
            ->where('n.date', $date)
            ->get(['n.reservation_unit_id', 'r.number as room_number', 'b.label as bed_label', 'br.number as bed_room_number'])
            ->mapWithKeys(static fn (object $night): array => [(int) $night->reservation_unit_id => $night->bed_label !== null
                ? trim(($night->bed_room_number ?? '').' · '.$night->bed_label, ' ·')
                : (string) $night->room_number])
            ->all();
    }
}
