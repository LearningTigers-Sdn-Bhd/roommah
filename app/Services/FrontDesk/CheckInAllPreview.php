<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Actions\FrontDesk\UnitStayResult;
use App\Data\FrontDesk\CheckInAllEndedStayData;
use App\Data\FrontDesk\CheckInAllPreviewData;
use App\Data\FrontDesk\EndedStayCheckInData;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\PermissionEnum;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Reservations\UnitNationality;
use Carbon\CarbonImmutable;

/**
 * Read-only preview for group check-in across all Confirmed units of a reservation.
 */
final class CheckInAllPreview
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private StayDay $stayDay,
        private EndedStayCheckIn $endedStayCheckIn,
        private CheckInCollection $checkInCollection,
        private CheckInGuards $guards,
        private UnitNationality $unitNationality,
        private FrontDeskRefusals $refusals,
    ) {}

    public function forReservation(Reservation $reservation, User $user): CheckInAllPreviewData
    {
        $property = $reservation->property()->with('settings')->firstOrFail();
        $businessDate = $this->currentBusinessDate->date($property);

        if ($businessDate === null) {
            return CheckInAllPreviewData::refused($this->refusals->message(UnitStayResult::REFUSAL_NO_BUSINESS_DATE));
        }

        $cardRequired = $this->guards->cardRequired($property);
        $autoAssign = (bool) $property->settings?->auto_assign_rooms;
        $canCollect = $user->can(PermissionEnum::PaymentRecord->value);
        $hasForeignTax = $this->guards->hasForeignTax($property->id);

        $units = $reservation->units()
            ->where('status', UnitStatus::Confirmed->value)
            ->with([
                'roomType',
                'guests.guest',
                'dayUse.room',
                'nights' => static fn ($nights) => $nights->whereBetween('date', [$businessDate->subDay()->toDateString(), $businessDate->addDay()->toDateString()]),
                'nights.room',
                'nights.bed',
            ])
            ->orderBy('id')
            ->get();

        $nationalities = $hasForeignTax ? $this->unitNationality->forUnits($units) : [];
        $rows = [];
        $endedStays = [];
        $readyUnits = [];

        foreach ($units as $unit) {
            /** @var ReservationUnit $unit */
            $isEndedStay = $this->endedStayCheckIn->isOffered($unit, $businessDate);
            $endedStay = $isEndedStay ? $this->endedStayData($unit, $user, $businessDate) : null;
            $endedStays[] = $endedStay;
            $day = $isEndedStay ? $this->endedStayCheckIn->lastNight($unit)->toDateString() : $this->stayDay->forCheckIn($unit, $businessDate)->toDateString();
            $inStay = $isEndedStay || ($unit->stay_type === StayType::DayUse
                ? $day === $unit->arrival_date->toDateString()
                : ($day >= $unit->arrival_date->toDateString() && $day < $unit->departure_date->toDateString()));
            $needsNationality = $inStay && $hasForeignTax && ($nationalities[$unit->id] ?? null) === null;
            $ready = $inStay && ! $needsNationality;
            $room = $this->resolveRoomLabel($unit, $day);

            if ($ready) {
                $readyUnits[] = $unit;
            }

            $rows[] = [
                'unitId' => $unit->id,
                'label' => $unit->roomType->name,
                'guest' => $unit->guests->firstWhere('is_primary', true)?->guest->full_name,
                'room' => $room,
                'cardsMissing' => $cardRequired ? $this->guards->missingCards($unit, $property) : 0,
                'ready' => $ready,
                'endedStay' => $isEndedStay,
                'moveTotal' => $endedStay?->newTotal,
                'needsNationality' => $needsNationality,
                'note' => $this->rowNote($unit, $inStay, $day, $room, $autoAssign, $needsNationality),
                'collection' => null,
            ];
        }

        $collections = $canCollect && $readyUnits !== [] ? $this->checkInCollection->forUnits($reservation, $readyUnits) : [];

        foreach ($rows as $index => $row) {
            $collection = $collections[$row['unitId']] ?? null;
            $rows[$index]['collection'] = $collection === null || $collection->isEmpty() ? null : $collection;
        }

        return new CheckInAllPreviewData(
            units: $rows,
            canCheckInWithoutCard: $user->can(PermissionEnum::FrontDeskCheckInWithoutCard->value),
            error: null,
            endedStay: $this->summarizeEndedStays(array_values(array_filter($endedStays))),
        );
    }

    private function resolveRoomLabel(ReservationUnit $unit, string $day): ?string
    {
        if ($unit->stay_type === StayType::DayUse) {
            return $unit->dayUse?->room->number;
        }

        $tonight = $unit->nights->first(static fn ($night): bool => $night->date->toDateString() === $day);

        return $tonight?->room !== null ? $tonight->room->number : $tonight?->bed?->label;
    }

    private function endedStayData(ReservationUnit $unit, User $user, CarbonImmutable $businessDate): EndedStayCheckInData
    {
        return new EndedStayCheckInData(
            arrival: $unit->arrival_date->format('j M'),
            departure: $unit->departure_date->format('j M'),
            lastNight: $this->endedStayCheckIn->lastNight($unit)->format('j M'),
            today: $businessDate->format('j M'),
            tomorrow: $businessDate->addDay()->format('j M'),
            newTotal: null,
            arrivingTodayBlocked: $user->can(PermissionEnum::ReservationsManage->value) ? null : (string) __('Ask someone who can change dates.'),
        );
    }

    /**
     * @param  list<EndedStayCheckInData>  $units
     */
    private function summarizeEndedStays(array $units): ?CheckInAllEndedStayData
    {
        if ($units === []) {
            return null;
        }

        $oneNight = array_all($units, static fn (EndedStayCheckInData $unit): bool => $unit->arrival === $unit->lastNight);

        return new CheckInAllEndedStayData(
            stayDates: $oneNight ? $units[0]->arrival.' → '.$units[0]->departure : __('the booked dates'),
            oneNight: $oneNight,
            lastNight: $units[0]->lastNight,
            today: $units[0]->today,
            tomorrow: $units[0]->tomorrow,
            arrivingTodayBlocked: array_find($units, static fn (EndedStayCheckInData $unit): bool => $unit->arrivingTodayBlocked !== null)?->arrivingTodayBlocked,
        );
    }

    private function rowNote(
        ReservationUnit $unit,
        bool $inStay,
        string $day,
        ?string $room,
        bool $autoAssign,
        bool $needsNationality,
    ): ?string {
        return match (true) {
            $needsNationality => (string) __('Needs the guest\'s nationality. Check in this room on its own.'),
            ! $inStay && $day < $unit->arrival_date->toDateString() => (string) __('Cannot check in yet: booked to arrive :date. Change dates first to check in early.', ['date' => $unit->arrival_date->format('d M Y')]),
            ! $inStay => (string) __('Cannot check in: the stay ended on :date.', ['date' => $unit->departure_date->format('d M Y')]),
            $room === null && $autoAssign => (string) __('No room yet. One is given at check-in.'),
            $room === null => (string) __('No room for tonight. Assign a room before check-in.'),
            default => null,
        };
    }
}
