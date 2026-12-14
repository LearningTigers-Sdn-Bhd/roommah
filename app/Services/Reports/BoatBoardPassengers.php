<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Reservations\BookingSourceType;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\UnitTransportLeg;
use App\Services\Transportation\BoatSeats;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** @phpstan-type Passenger array{legId: ?int, unitId: int, reservationId: int, reservation: string, direction: string, time: string, chargeType: ?string, room: string, leadGuest: ?string, phone: ?string, source: string, adults: int, children: int, total: int, boarded: bool, note: ?string} */
final class BoatBoardPassengers
{
    public function __construct(private readonly BoatSeats $seats, private readonly UnitRoomLabels $rooms) {}

    /**
     * One row per recorded leg or overnight unit with a boat still to set. Reads one direction and date at a time.
     *
     * @param  array<int, ?int>  $mains  Lowest stored run ID per departure, null for the implicit main.
     * @param  non-empty-list<int>|null  $rowKeys
     * @return iterable<array{string, Passenger}>
     */
    public function rows(Property $property, string $date, TransportDirection $direction, string $tab, bool $canViewGuests, array $mains, ?array $rowKeys): iterable
    {
        $in = $direction === TransportDirection::In;
        $dateField = $this->seats->dateField($direction);
        $status = $in ? [UnitStatus::Confirmed] : [UnitStatus::Confirmed, UnitStatus::CheckedIn];
        $units = ReservationUnit::query()
            ->where('property_id', $property->id)->where($dateField, $date)
            ->whereIn('status', UnitStatus::holdingInventory());

        $legs = UnitTransportLeg::query()
            ->where('property_id', $property->id)->where('mode', TransportMode::Boat)->where('direction', $direction)
            ->whereIn('reservation_unit_id', (clone $units)->select('id'))
            ->when($tab === 'other', fn (Builder $query) => $query->whereIn('charge_type', [TransportChargeType::Private, TransportChargeType::Own]))
            ->when($tab === 'in' || $tab === 'out', fn (Builder $query) => $query->where('charge_type', TransportChargeType::PerPerson))
            ->when($rowKeys !== null, fn (Builder $query) => $query->whereIntegerInRaw('id', $rowKeys ?? []))
            ->get(['id', 'reservation_unit_id', 'charge_type', 'transport_departure_id', 'transport_run_id', 'ticked_at', 'note'])
            ->keyBy('reservation_unit_id');

        $units->where(function (Builder $query) use ($property, $direction, $tab, $status, $legs, $rowKeys): void {
            $query->whereIntegerInRaw('id', $legs->keys()->all());

            if ($tab !== 'other' && $rowKeys === null) {
                $query->orWhere(function (Builder $missing) use ($property, $direction, $status): void {
                    $missing->where('stay_type', StayType::Overnight)->whereIn('status', $status)
                        ->whereNotIn('id', UnitTransportLeg::query()->select('reservation_unit_id')
                            ->where('property_id', $property->id)->where('mode', TransportMode::Boat)->where('direction', $direction));
                });
            }
        });

        $units->with(['roomType:id,name', 'reservation' => fn ($query) => $query->where('property_id', $property->id)
            ->select('id', 'reference', 'booking_source_id', 'company_id', 'booker_guest_id'),
            'reservation.company:id,name', 'reservation.bookingSource:id,name,type']);

        if ($canViewGuests) {
            $guest = fn ($query) => $query->where('property_id', $property->id)->select('id', 'full_name', 'phone');
            $units->with([
                'guests' => fn ($query) => $query->select('id', 'reservation_unit_id', 'guest_id')->orderByDesc('is_primary')->orderBy('id'),
                'guests.guest' => $guest,
                'reservation.booker' => $guest,
            ]);
        }

        $night = $in ? $date : CarbonImmutable::parse($date)->subDay()->toDateString();

        $batches = $units->orderBy($in ? 'arrival_time' : 'departure_time')->orderBy('id')->lazy(250)->chunk(250);

        foreach ($batches as $batch) {
            // Label the actual first/last night, even if a different night has an assignment.
            $labels = $this->rooms->forUnitsOn(array_values($batch->map(static fn (ReservationUnit $unit): int => $unit->id)->all()), $night);

            foreach ($batch as $unit) {
                $leg = $legs->get($unit->id);
                $key = match ($leg?->charge_type) {
                    null => 'not-set',
                    TransportChargeType::Private => 'charter',
                    TransportChargeType::Own => 'own',
                    TransportChargeType::PerPerson => $this->sailingKey($leg, $mains),
                    default => null,
                };

                if ($key !== null) {
                    yield [$key, $this->passenger($unit, $direction, $leg, $labels[$unit->id] ?? null, $canViewGuests)];
                }
            }
        }
    }

    /** @return Passenger */
    private function passenger(ReservationUnit $unit, TransportDirection $direction, ?UnitTransportLeg $leg, ?string $room, bool $canViewGuests): array
    {
        $reservation = $unit->reservation;
        $guest = $canViewGuests ? ($unit->guests->first()->guest ?? $reservation->booker) : null;
        $source = $reservation->bookingSource;

        return [
            'legId' => $leg?->id,
            'unitId' => $unit->id,
            'reservationId' => $unit->reservation_id,
            'reservation' => $reservation->reference,
            'direction' => $direction->value,
            'time' => substr($direction === TransportDirection::In ? $unit->arrival_time : $unit->departure_time, 0, 5),
            'chargeType' => $leg?->charge_type->value,
            'room' => $room ?? $unit->roomType->name,
            'leadGuest' => $guest?->full_name,
            'phone' => $guest?->phone,
            'source' => $reservation->company->name ?? (in_array($source->type, [BookingSourceType::Direct, BookingSourceType::WalkIn], true)
                ? __('Direct booking') : $source->name),
            'adults' => $unit->adults,
            'children' => $unit->children,
            'total' => $unit->adults + $unit->children,
            'boarded' => $leg?->ticked_at !== null,
            'note' => $leg?->note,
        ];
    }

    /** @param array<int, ?int> $mains */
    private function sailingKey(UnitTransportLeg $leg, array $mains): string
    {
        $departureId = $leg->transport_departure_id;
        $runId = $leg->transport_run_id ?? ($departureId === null ? null : ($mains[$departureId] ?? null));

        return match (true) {
            $runId !== null => 'run:'.$runId,
            $departureId !== null => 'departure:'.$departureId,
            // An old per-person leg from before timetables needs follow-up too.
            default => 'not-set',
        };
    }
}
