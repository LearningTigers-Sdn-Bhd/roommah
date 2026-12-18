<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\StayView;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\SellUnit;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Folio\FolioBalance;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Fixed-query-count read model for Timeline View and Room View (window, rows, and stays).
 * Never double-counts private rooms vs dorm beds, and filters guest/folio data by permission.
 */
final class StayViewQuery
{
    public function __construct(
        private CurrentBusinessDate $businessDate,
        private FolioBalance $folioBalance,
    ) {}

    /**
     * @return array{from: string, to: string, today: string, business_date: string, dates: list<string>}
     */
    public function window(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $property->loadMissing('settings');
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');
        $today = CarbonImmutable::now($timeZone)->startOfDay();
        $businessDate = $this->businessDate->date($property) ?? $today;

        $dates = [];
        $cursor = $from->startOfDay();
        $end = $to->startOfDay();

        while ($cursor->lte($end)) {
            $dates[] = $cursor->toDateString();
            $cursor = $cursor->addDay();
        }

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => $today->toDateString(),
            'business_date' => $businessDate->toDateString(),
            'dates' => $dates,
        ];
    }

    /**
     * One row per active private room, or one row per active bed of a dorm room type (no double counting).
     *
     * @return list<array<string, mixed>>
     */
    public function rows(Property $property): array
    {
        $property->loadMissing('settings');
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');
        $day = ($this->businessDate->date($property) ?? CarbonImmutable::now($timeZone)->startOfDay())->toDateString();

        $rooms = Room::query()
            ->where('property_id', $property->id)
            ->active()
            ->ordered()
            ->with([
                'roomType:id,name,sell_unit,position',
                'roomGroup:id,name,position',
                'status',
                'beds' => static fn ($q) => $q->active()->ordered()->with('status'),
            ])
            ->get();

        $rows = [];

        foreach ($rooms as $room) {
            if ($room->roomType->sell_unit === SellUnit::Bed) {
                foreach ($room->beds as $bed) {
                    $rows[] = $this->rowPayload($room, $bed, $day);
                }

                continue;
            }

            $rows[] = $this->rowPayload($room, null, $day);
        }

        return $rows;
    }

    /**
     * Overnight units holding at least one night in the window. Permission-filters guest names and balance-due flag.
     *
     * @return list<array<string, mixed>>
     */
    public function stays(
        Property $property,
        CarbonImmutable $from,
        CarbonImmutable $to,
        bool $canViewGuests,
        bool $canViewFolio,
    ): array {
        $units = ReservationUnit::query()
            ->where('property_id', $property->id)
            ->where('stay_type', StayType::Overnight->value)
            ->whereIn('status', [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value])
            ->whereDate('arrival_date', '<=', $to)
            ->whereDate('departure_date', '>', $from)
            ->with([
                'reservation' => static fn ($q) => $q
                    ->select('id', 'reference', 'group_name', 'booking_source_id', 'created_at')
                    ->withCount(['units as live_units_count' => static fn ($u) => $u->whereIn('status', [
                        UnitStatus::Confirmed->value,
                        UnitStatus::CheckedIn->value,
                    ])]),
                'reservation.bookingSource:id,name,type',
                'roomType:id,name,sell_unit',
                'nights' => static fn ($q) => $q->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->orderBy('date'),
                'guests' => static fn ($q) => $q->where('is_primary', true),
                'guests.guest:id,full_name,nationality_code',
            ])
            ->orderBy('arrival_date')
            ->orderBy('id')
            ->get();

        $balances = $canViewFolio && $units->isNotEmpty()
            ? $this->folioBalance->forReservations($property->id, array_values(array_map(intval(...), $units->pluck('reservation_id')->unique()->all())))
            : [];
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');

        return array_values($units->map(function (ReservationUnit $unit) use ($balances, $timeZone, $canViewGuests, $canViewFolio): array {
            $primaryGuest = $canViewGuests ? $unit->guests->firstWhere('is_primary', true)?->guest : null;

            return [
                'unit_id' => $unit->id,
                'reservation_id' => $unit->reservation_id,
                'reference' => $unit->reservation->reference,
                'group_name' => $unit->reservation->group_name,
                'unit_count' => (int) ($unit->reservation->live_units_count ?? 1),
                'room_type_id' => $unit->room_type_id,
                'sell_unit' => $unit->roomType->sell_unit->value,
                'status' => $unit->status->value,
                'arrival_date' => $unit->arrival_date->toDateString(),
                'departure_date' => $unit->departure_date->toDateString(),
                'adults' => $unit->adults,
                'children' => $unit->children,
                'guest_name' => $primaryGuest?->full_name,
                'arrival_time' => $unit->arrival_time,
                'departure_time' => $unit->departure_time,
                'nationality_code' => $primaryGuest?->nationality_code,
                'source' => $unit->reservation->bookingSource === null ? null : [
                    'id' => $unit->reservation->bookingSource->id,
                    'name' => $unit->reservation->bookingSource->name,
                    'type' => $unit->reservation->bookingSource->type->value,
                ],
                'booked_on' => $unit->reservation->created_at?->setTimezone($timeZone)->toDateString(),
                'balance_due' => $canViewFolio ? BigDecimal::of($balances[$unit->reservation_id] ?? '0.00')->isPositive() : null,
                'is_package_plan' => false,
                'can_drag' => in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true),
                'segments' => $this->segments($unit->nights, $unit->room_type_id),
            ];
        })->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function rowPayload(Room $room, ?Bed $bed, string $businessDate): array
    {
        $status = $bed !== null
            ? ($bed->status !== null ? $bed->status->status : HousekeepingStatus::Clean)
            : ($room->status !== null ? $room->status->status : HousekeepingStatus::Clean);

        return [
            'row_key' => $bed !== null ? 'bed-'.$bed->id : 'room-'.$room->id,
            'room_id' => $room->id,
            'bed_id' => $bed?->id,
            'number' => $room->number,
            'bed_label' => $bed?->label,
            'room_type_id' => $room->room_type_id,
            'room_type_name' => $room->roomType->name,
            'sell_unit' => $room->roomType->sell_unit->value,
            'room_group_id' => $room->room_group_id,
            'room_group_name' => $room->roomGroup?->name,
            'housekeeping_status' => $status->value,
            'do_not_disturb' => $room->status?->do_not_disturb_on?->toDateString() === $businessDate,
        ];
    }

    /**
     * @param  Collection<int, UnitNight>  $nights
     * @return list<array{row_key: string, first_night: string, last_night: string}>
     */
    private function segments(Collection $nights, int $roomTypeId): array
    {
        /** @var list<array{row_key: string, first_night: string, last_night: string}> $runs */
        $runs = [];
        $last = null;

        foreach ($nights as $night) {
            $rowKey = match (true) {
                $night->bed_id !== null => 'bed-'.$night->bed_id,
                $night->room_id !== null => 'room-'.$night->room_id,
                default => 'unassigned-'.$roomTypeId,
            };

            $date = $night->date->toDateString();
            $continues = $last !== null && $last['row_key'] === $rowKey && $last['date']->addDay()->toDateString() === $date;

            if ($continues) {
                $idx = array_key_last($runs);
                $runs[$idx] = [
                    'row_key' => $runs[$idx]['row_key'],
                    'first_night' => $runs[$idx]['first_night'],
                    'last_night' => $date,
                ];
            } else {
                $runs[] = ['row_key' => $rowKey, 'first_night' => $date, 'last_night' => $date];
            }

            $last = ['row_key' => $rowKey, 'date' => $night->date];
        }

        return array_values($runs);
    }
}
