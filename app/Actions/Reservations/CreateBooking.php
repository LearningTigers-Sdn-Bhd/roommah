<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Guests\CreateGuest;
use App\Actions\Guests\UpdateGuest;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewReservationData;
use App\Data\Reservations\UnitPickData;
use App\Models\Companies\Company;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Orchestrates guest resolution, reservation creation, occupant attachment, and room/bed picks in one transaction.
 * Any refusal rolls back every write including newly created guests and the document reference.
 */
final class CreateBooking
{
    public function __construct(
        private CreateGuest $createGuest,
        private UpdateGuest $updateGuest,
        private CreateReservation $createReservation,
        private AttachGuest $attachGuest,
        private AssignRoom $assignRoom,
        private AssignBed $assignBed,
    ) {}

    public function __invoke(?User $actor, Property $property, NewBookingData $data): BookingResult
    {
        if ($data->guests === []) {
            return BookingResult::refused(BookingResult::REFUSAL_BOOKER_REQUIRED);
        }

        try {
            return DB::transaction(function () use ($actor, $property, $data): BookingResult {
                // The company before the room types, everywhere, so credit checks cannot deadlock.
                if ($data->companyId !== null) {
                    Company::query()->where('property_id', $property->id)->lockForUpdate()->find($data->companyId);
                }

                // Lock touched room types in ascending ID order before writing guests or sequences so concurrent bookings never deadlock.
                $roomTypeIds = array_values(array_unique(array_map(
                    static fn ($line): int => $line->roomTypeId,
                    $data->units,
                )));
                sort($roomTypeIds);

                if ($roomTypeIds !== []) {
                    RoomType::query()
                        ->where('property_id', $property->id)
                        ->whereIn('id', $roomTypeIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get(['id']);
                }

                $guestIds = [];

                foreach ($data->guests as $index => $tab) {
                    $guestIds[$index] = $this->resolveGuest($actor, $property, $tab, $index);
                }

                $result = ($this->createReservation)($actor, $property, new NewReservationData(
                    bookerGuestId: $guestIds[0],
                    bookingSource: $data->bookingSource,
                    units: $data->units,
                    billingMode: $data->billingMode,
                    collectedTaxesPayer: $data->collectedTaxesPayer,
                    externalReference: $data->externalReference,
                    companyId: $data->companyId,
                    groupName: $data->groupName,
                    notes: $data->notes,
                    salesPersonId: $data->salesPersonId,
                    marketSegmentId: $data->marketSegmentId,
                    creditOverrideReason: $data->creditOverrideReason,
                    remarks: $data->remarks,
                ));

                if ($result->isRefused()) {
                    throw new BookingRefused(BookingResult::refused(
                        (string) $result->refusal,
                        lineIndex: $result->lineIndex,
                        date: $result->date,
                    ));
                }

                $reservation = $result->reservation;
                $units = $reservation->units()->orderBy('id')->get()->values();

                $this->attachGuests($actor, $data, $guestIds, $units);
                $this->assignPicks($actor, $property, $data, $units);

                return BookingResult::created($reservation);
            });
        } catch (BookingRefused $refused) {
            return $refused->result;
        }
    }

    private function resolveGuest(?User $actor, Property $property, NewBookingGuestData $tab, int $index): int
    {
        if ($tab->guestId === null) {
            if (trim((string) ($tab->profile['full_name'] ?? '')) === '') {
                throw new BookingRefused(BookingResult::refused(BookingResult::REFUSAL_GUEST_NAME_REQUIRED, guestIndex: $index));
            }

            return ($this->createGuest)($actor, $property, $tab->profile, identity: $tab->identity)->id;
        }

        $guest = Guest::query()
            ->where('property_id', $property->id)
            ->notMerged()
            ->whereNull('anonymized_at')
            ->find($tab->guestId);

        if ($guest === null) {
            throw new BookingRefused(BookingResult::refused(AttachGuestResult::REFUSAL_GUEST_NOT_FOUND, guestIndex: $index));
        }

        if ($tab->updateProfile && $tab->profile !== []) {
            if (! ($this->updateGuest)($actor, $guest, $tab->profile)) {
                throw new BookingRefused(BookingResult::refused(AttachGuestResult::REFUSAL_GUEST_NOT_FOUND, guestIndex: $index));
            }
        }

        return $guest->id;
    }

    /**
     * @param  array<int, int>  $guestIds
     * @param  Collection<int, ReservationUnit>  $units
     */
    private function attachGuests(?User $actor, NewBookingData $data, array $guestIds, Collection $units): void
    {
        foreach ($data->guests as $index => $tab) {
            if ($tab->unitIndex === null) {
                continue;
            }

            $unit = $units->get($tab->unitIndex);

            if ($unit === null) {
                throw new BookingRefused(BookingResult::refused(
                    BookingResult::REFUSAL_UNIT_NOT_FOUND,
                    unitIndex: $tab->unitIndex,
                    guestIndex: $index,
                ));
            }

            $result = ($this->attachGuest)($actor, $unit, Guest::query()->findOrFail($guestIds[$index]));

            if ($result->isRefused()) {
                throw new BookingRefused(BookingResult::refused(
                    (string) $result->refusal,
                    unitIndex: $tab->unitIndex,
                    guestIndex: $index,
                ));
            }
        }
    }

    /**
     * @param  Collection<int, ReservationUnit>  $units
     */
    private function assignPicks(?User $actor, Property $property, NewBookingData $data, Collection $units): void
    {
        foreach ($data->picks as $pick) {
            if ($pick->roomId === null && $pick->bedId === null) {
                continue;
            }

            $unit = $units->get($pick->unitIndex);

            if ($unit === null) {
                throw new BookingRefused(BookingResult::refused(BookingResult::REFUSAL_UNIT_NOT_FOUND, unitIndex: $pick->unitIndex));
            }

            $result = $this->assign($actor, $property, $unit, $pick);

            if ($result->isRefused()) {
                throw new BookingRefused(BookingResult::refused(
                    (string) $result->refusal,
                    unitIndex: $pick->unitIndex,
                    date: $result->date,
                ));
            }
        }
    }

    private function assign(?User $actor, Property $property, ReservationUnit $unit, UnitPickData $pick): AssignmentResult
    {
        if ($pick->roomId !== null) {
            $room = Room::query()->where('property_id', $property->id)->find($pick->roomId);

            return $room === null
                ? AssignmentResult::refused(AssignmentResult::REFUSAL_ROOM_NOT_FOUND)
                : ($this->assignRoom)($actor, $unit, $room);
        }

        $bed = Bed::query()->whereHas('room', static fn ($rooms) => $rooms->where('property_id', $property->id))->find($pick->bedId);

        return $bed === null
            ? AssignmentResult::refused(AssignmentResult::REFUSAL_BED_NOT_FOUND)
            : ($this->assignBed)($actor, $unit, $bed);
    }
}
