<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Data\Owners\OwnerStayRowData;
use App\Enums\Reservations\UnitStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use stdClass;

/**
 * The stays in an owner's rooms. A stay is one reservation unit in one room, with the owner's own nights of it. The
 * query selects counts, dates, the unit status and the booking source name, and nothing else: no guest, no contact, no
 * confirmation code, no note and no other room of the booking.
 */
final class OwnerStays
{
    private const int PER_PAGE = 25;

    /**
     * @return LengthAwarePaginator<int, OwnerStayRowData>
     */
    public function forRange(UnitOwnerScope $scope, CarbonImmutable $from, CarbonImmutable $to, ?int $roomId, int $page, bool $showAmounts): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<int, OwnerStayRowData> */
        return $this->stays($scope, $showAmounts)
            ->where('reservation_units.arrival_date', '<=', $to->toDateString())
            ->where('reservation_units.departure_date', '>', $from->toDateString())
            ->when($roomId !== null, fn (Builder $stays) => $stays->where('rooms.id', $roomId))
            ->havingRaw('count(*) filter (where unit_nights.date between ? and ?) > 0', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('first_night')
            ->orderByDesc('reservation_units.id')
            ->orderBy('rooms.id')
            ->paginate(self::PER_PAGE, page: $page)
            ->through(self::row(...));
    }

    /**
     * The next stays by first owned night, from today.
     *
     * @return list<OwnerStayRowData>
     */
    public function upcoming(UnitOwnerScope $scope, CarbonImmutable $today, int $limit, bool $showAmounts): array
    {
        $stays = $this->stays($scope, $showAmounts)
            ->where('reservation_units.departure_date', '>', $today->toDateString())
            ->havingRaw('min(unit_nights.date) >= ?', [$today->toDateString()])
            ->orderBy('first_night')
            ->orderBy('reservation_units.id')
            ->orderBy('rooms.id')
            ->limit($limit)
            ->get();

        return array_values(array_map(self::row(...), $stays->all()));
    }

    private function stays(UnitOwnerScope $scope, bool $showAmounts): Builder
    {
        // ponytail: a unit that returns to the same room after another room forms one row with a gap. Split by
        // contiguous nights when owners ask for it.
        return $scope->nights()
            ->join('rooms', 'rooms.id', '=', 'unit_nights.room_id')
            ->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
            ->leftJoin('reservations', fn (JoinClause $join) => $join
                ->on('reservations.id', '=', 'reservation_units.reservation_id')
                ->where('reservations.property_id', $scope->propertyId()))
            ->leftJoin('booking_sources', fn (JoinClause $join) => $join
                ->on('booking_sources.id', '=', 'reservations.booking_source_id')
                ->where('booking_sources.property_id', $scope->propertyId()))
            ->where('rooms.property_id', $scope->propertyId())
            ->groupBy('reservation_units.id', 'rooms.id', 'room_types.id', 'booking_sources.id')
            ->select([
                'rooms.number as room_number',
                'room_types.name as room_type_name',
                'reservation_units.adults',
                'reservation_units.children',
                'reservation_units.status',
                'booking_sources.name as source',
            ])
            ->selectRaw('min(unit_nights.date) as first_night, max(unit_nights.date) as last_night, count(*) as nights')
            ->selectRaw($showAmounts ? 'sum(unit_nights.amount) as amount' : 'null as amount');
    }

    private static function row(stdClass $stay): OwnerStayRowData
    {
        $adults = trans_choice(':count adult|:count adults', (int) $stay->adults);
        $children = (int) $stay->children > 0 ? ', '.trans_choice(':count child|:count children', (int) $stay->children) : '';

        return new OwnerStayRowData(
            roomNumber: (string) $stay->room_number,
            roomTypeName: (string) $stay->room_type_name,
            firstNight: substr((string) $stay->first_night, 0, 10),
            lastNight: substr((string) $stay->last_night, 0, 10),
            nights: (int) $stay->nights,
            guests: $adults.$children,
            status: (string) $stay->status,
            statusLabel: UnitStatus::from((string) $stay->status)->label(),
            source: $stay->source === null ? null : (string) $stay->source,
            amount: $stay->amount === null ? null : (string) $stay->amount,
        );
    }
}
