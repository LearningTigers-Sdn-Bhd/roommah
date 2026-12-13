<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\StayView;

use App\Models\Property\Property;
use App\Models\Rooms\RoomBlock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lightweight version/refresh token for Timeline View polling (targets <50ms with bounded aggregate queries).
 */
final class StayViewVersion
{
    /**
     * @return array{version: string, from: string, to: string}
     */
    public function forWindow(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $pid = $property->id;
        $fromStr = $from->toDateString();
        $toStr = $to->toDateString();

        $units = DB::table('reservation_units')
            ->where('property_id', $pid)
            ->where('arrival_date', '<=', $toStr)
            ->where('departure_date', '>', $fromStr)
            ->selectRaw('COUNT(*) as c, MAX(updated_at) as m')
            ->first();

        $nights = DB::table('unit_nights')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->where('reservation_units.property_id', $pid)
            ->whereBetween('unit_nights.date', [$fromStr, $toStr])
            ->selectRaw('COUNT(*) as c, MAX(unit_nights.room_id) as r, MAX(unit_nights.bed_id) as b')
            ->first();

        $blocks = RoomBlock::query()
            ->where('property_id', $pid)
            ->open()
            ->overlapping($fromStr, $toStr)
            ->selectRaw('COUNT(*) as c, MAX(updated_at) as m')
            ->first();

        $statuses = DB::table('room_statuses')
            ->join('rooms', 'rooms.id', '=', 'room_statuses.room_id')
            ->where('rooms.property_id', $pid)
            ->selectRaw('MAX(room_statuses.updated_at) as m')
            ->first();

        $token = hash('sha256', json_encode([
            $pid,
            $fromStr,
            $toStr,
            $units,
            $nights,
            $blocks,
            $statuses,
        ], JSON_THROW_ON_ERROR));

        return [
            'version' => substr($token, 0, 24),
            'from' => $fromStr,
            'to' => $toStr,
        ];
    }
}
