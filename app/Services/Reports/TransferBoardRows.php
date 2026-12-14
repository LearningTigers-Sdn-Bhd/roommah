<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Reservations\UnitStatus;
use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\UnitTransportLeg;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @phpstan-type Crew array{id: int, name: string, worksFor: ?string}
 * @phpstan-type Vehicle array{id: int, name: string, registration: ?string, seats: ?int}
 * @phpstan-type Transfer array{legId: int, unitId: int, reservationId: int, reservation: string, room: string, direction: string, pickupTime: string, routeId: ?int, routeName: ?string, place: ?string, minutes: ?int, part: int, partCount: int, handoverNote: ?string, chargeType: string, adults: int, children: int, total: int, flightNumber: ?string, bags: ?int, note: ?string, ticked: bool, leadGuest: ?string, phone: ?string, party: ?string, runId: ?int, leavesAt: ?string, vehicle: ?Vehicle, driver: ?Crew, guide: ?Crew}
 */
final class TransferBoardRows
{
    public function __construct(private readonly UnitRoomLabels $rooms) {}

    /**
     * @param  non-empty-list<int>|null  $rowKeys
     * @return list<Transfer>
     */
    public function forDate(Property $property, string $date, bool $canViewGuests, bool $manifest = false, ?array $rowKeys = null): array
    {
        $legs = UnitTransportLeg::query()
            ->where('property_id', $property->id)->where('mode', TransportMode::Road)
            ->whereHas('unit', fn (Builder $units) => $units->where('property_id', $property->id)
                ->whereIn('status', UnitStatus::holdingInventory())
                ->where(fn (Builder $movement) => $movement
                    ->where(fn (Builder $arriving) => $arriving->where('unit_transport_legs.direction', TransportDirection::In)->where('arrival_date', $date))
                    ->orWhere(fn (Builder $leaving) => $leaving->where('unit_transport_legs.direction', TransportDirection::Out)->where('departure_date', $date))))
            ->orderBy('pickup_time')->orderBy('id')->get([
                'id', 'reservation_unit_id', 'direction', 'part', 'charge_type', 'transport_route_id', 'transport_run_id',
                'pickup_time', 'flight_number', 'bags', 'note', 'handover_note', 'ticked_at',
            ]);

        $parts = ['in' => [], 'out' => []];
        $unitIds = [];
        $selected = $rowKeys === null ? null : array_fill_keys($rowKeys, true);
        foreach ($legs as $leg) {
            $key = $leg->direction->value;
            $unitId = $leg->reservation_unit_id;
            $parts[$key][$unitId] = ($parts[$key][$unitId] ?? 0) + 1;
            if ($selected === null || isset($selected[$leg->id])) {
                $unitIds[$key][$unitId] = true;
            }
        }

        if ($selected !== null) {
            $legs = $legs->filter(static fn (UnitTransportLeg $leg): bool => isset($selected[$leg->id]));
        }

        $relations = [
            'unit:id,reservation_id,room_type_id,adults,children', 'unit.roomType:id,name',
            'unit.reservation:id,reference,booker_guest_id',
            'route' => fn ($query) => $query->where('property_id', $property->id)->where('mode', TransportMode::Road)
                ->select('id', 'name', 'place', 'minutes'),
            'run' => fn ($query) => $query->where('property_id', $property->id)->where('mode', TransportMode::Road)
                ->where('kind', RunKind::Guests)->where('date', $date)->select('id', 'direction', 'leaves_at', 'vehicle_id'),
            'run.vehicle' => fn ($query) => $query->where('property_id', $property->id)->where('mode', TransportMode::Road)
                ->select('id', 'name', 'registration', 'seats'),
            'run.crew' => fn ($query) => $query->where('transport_crew.property_id', $property->id)
                ->select('transport_crew.id', 'transport_crew.name', 'transport_crew.works_for'),
        ];

        if ($canViewGuests) {
            $guest = fn ($query) => $query->where('property_id', $property->id)
                ->select($manifest ? ['id', 'full_name', 'phone', 'nationality_code', 'date_of_birth'] : ['id', 'full_name']);
            $relations += [
                'unit.guests' => fn ($query) => $query->select('id', 'reservation_unit_id', 'guest_id')->orderByDesc('is_primary')->orderBy('id'),
                'unit.guests.guest' => $guest,
                'unit.reservation.booker' => $guest,
            ];
        }

        $legs->load($relations);
        $day = CarbonImmutable::parse($date);
        $rooms = [
            TransportDirection::In->value => $this->rooms->forUnitsOn(array_keys($unitIds['in'] ?? []), $date),
            TransportDirection::Out->value => $this->rooms->forUnitsOn(array_keys($unitIds['out'] ?? []), $day->subDay()->toDateString()),
        ];
        $guests = [];
        $rows = [];
        foreach ($legs as $leg) {
            $key = $leg->direction->value;
            $unitId = $leg->reservation_unit_id;
            $unit = $leg->unit;
            $room = $rooms[$key][$unitId] ?? '';
            [$lead, $phone, $party] = $canViewGuests ? ($guests[$unitId] ??= $this->guestDetails($unit, $day, $manifest)) : [null, null, null];
            $run = $leg->run?->direction === $leg->direction ? $leg->run : null;
            $vehicle = $run?->vehicle;
            [$driver, $guide] = $run === null ? [null, null] : $this->crew($run);

            $rows[] = [
                'legId' => $leg->id, 'unitId' => $unitId, 'reservationId' => $unit->reservation_id,
                'reservation' => $unit->reservation->reference, 'room' => $room === '' ? $unit->roomType->name : $room,
                'direction' => $key, 'pickupTime' => substr((string) $leg->pickup_time, 0, 5),
                'routeId' => $leg->route?->id, 'routeName' => $leg->route?->name, 'place' => $leg->route?->place, 'minutes' => $leg->route?->minutes,
                'part' => $leg->part, 'partCount' => $parts[$key][$unitId], 'handoverNote' => $leg->handover_note,
                'chargeType' => $leg->charge_type->value, 'adults' => $unit->adults, 'children' => $unit->children,
                'total' => $unit->unitGuestCount(), 'flightNumber' => $leg->flight_number, 'bags' => $leg->bags,
                'note' => $leg->note, 'ticked' => $leg->ticked_at !== null, 'leadGuest' => $lead, 'phone' => $phone, 'party' => $party,
                'runId' => $run?->id, 'leavesAt' => $run === null ? null : substr((string) $run->leaves_at, 0, 5),
                'vehicle' => $vehicle === null ? null : [
                    'id' => $vehicle->id, 'name' => $vehicle->name, 'registration' => $vehicle->registration, 'seats' => $vehicle->seats,
                ],
                'driver' => $driver, 'guide' => $guide,
            ];
        }

        return $rows;
    }

    /** @return array{?Crew, ?Crew} Driver, guide. */
    public function crew(TransportRun $run): array
    {
        $driver = $guide = null;
        foreach ($run->crew as $member) {
            /** @var Pivot $pivot */
            $pivot = $member->getRelation('pivot');
            if ($pivot->getAttribute('in_charge')) {
                $driver = $this->crewMember($member);
            } else {
                $guide ??= $this->crewMember($member);
            }
        }

        return [$driver, $guide];
    }

    /** @return Crew */
    private function crewMember(TransportCrewMember $member): array
    {
        return ['id' => $member->id, 'name' => $member->name, 'worksFor' => $member->works_for];
    }

    /** @return array{?string, ?string, ?string} Name, phone, party. */
    private function guestDetails(ReservationUnit $unit, CarbonImmutable $day, bool $manifest): array
    {
        $guests = $unit->guests->pluck('guest')->filter();
        $lead = $guests->first() ?? $unit->reservation->booker;
        if (! $manifest) {
            return [$lead?->full_name, null, null];
        }

        if ($guests->isEmpty() && $lead !== null) {
            $guests->push($lead);
        }

        $party = $guests->map(static function (Guest $guest) use ($day): string {
            $details = array_filter([
                $guest->nationality_code,
                $guest->date_of_birth === null || $guest->date_of_birth->gt($day) ? null : (string) (int) $guest->date_of_birth->diffInYears($day),
            ], static fn (?string $value): bool => $value !== null && $value !== '');

            return $guest->full_name.($details === [] ? '' : ' ('.implode(', ', $details).')');
        });
        $unnamed = $unit->unitGuestCount() - $guests->count();
        if ($unnamed > 0) {
            $party->push(__('+:count not named', ['count' => $unnamed]));
        }

        return [$lead?->full_name, $lead?->phone, $party->implode(' · ')];
    }
}
