<?php

declare(strict_types=1);

namespace App\Services\GuestRequests;

use App\Enums\Reservations\UnitStatus;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GuestRequestOptions
{
    public function __construct(private GuestRequestDay $day) {}

    /** @return list<array{value: string, label: string}> */
    public function rooms(Property $property, bool $forFilter = false): array
    {
        $rooms = Room::query()->where('property_id', $property->id)->ordered();
        if ($forFilter) {
            $rooms->whereIn('id', GuestRequest::query()->where('property_id', $property->id)->select('room_id'));
        } else {
            $rooms->active();
        }

        return array_values($rooms->get(['id', 'number', 'archived_at'])
            ->map(static fn (Room $room): array => [
                'value' => (string) $room->id,
                'label' => $room->archived_at === null ? $room->number : __(':number (archived)', ['number' => $room->number]),
            ])->all());
    }

    /** @return list<array{value: string, label: string}> */
    public function assignees(Property $property): array
    {
        // Viewing requests does not grant access to the staff directory.
        return array_values(User::query()
            ->whereIn('id', GuestRequest::query()->where('property_id', $property->id)->select('assigned_to'))
            ->orderBy('name')->orderBy('id')->get(['id', 'name'])
            ->map(static fn (User $user): array => ['value' => (string) $user->id, 'label' => $user->name])->all());
    }

    /**
     * Include past stays only on an exact reservation lookup, not the full property history.
     *
     * @return list<array{value: string, label: string}>
     */
    public function stays(Property $property, ?string $reference = null): array
    {
        $night = DB::table('unit_nights')
            ->whereColumn('reservation_unit_id', 'u.id')
            ->where(static fn ($query) => $query->whereNotNull('room_id')->orWhereNotNull('bed_id'))
            ->orderByRaw('date = ? desc', [$this->day->for($property)->toDateString()])
            ->orderBy('date')->limit(1)->select('room_id', 'bed_id');

        $units = DB::table('reservation_units as u')
            ->where('u.property_id', $property->id)
            ->join('reservations as r', 'r.id', '=', 'u.reservation_id')
            ->where('r.property_id', $property->id)
            ->leftJoinLateral($night, 'n')
            ->leftJoin('beds as b', 'b.id', '=', 'n.bed_id')
            ->leftJoin('unit_day_uses as d', 'd.reservation_unit_id', '=', 'u.id')
            ->leftJoin('rooms as room', static fn (JoinClause $join) => $join
                ->on('room.id', '=', DB::raw('coalesce(n.room_id, b.room_id, d.room_id)'))
                ->on('room.property_id', '=', 'u.property_id'))
            ->where('u.status', $reference === null ? UnitStatus::CheckedIn->value : UnitStatus::CheckedOut->value)
            ->when($reference !== null, static fn ($query) => $query->where('r.reference', Str::upper((string) $reference)))
            ->orderBy('room.number')->orderBy('b.label')->orderBy('u.id')
            ->select(['u.id', 'r.reference', 'room.number', 'b.label as bed'])
            ->selectRaw('row_number() over (partition by u.reservation_id order by u.id) as ordinal')
            ->get();

        return array_values($units->map(static fn (object $unit): array => [
            'value' => (string) $unit->id,
            'label' => implode(' · ', array_filter([
                $unit->reference,
                $unit->number === null ? __('Stay :position', ['position' => $unit->ordinal]) : __('Room :number', ['number' => $unit->number]),
                $unit->number === null ? null : $unit->bed,
            ], is_string(...))),
        ])->all());
    }
}
