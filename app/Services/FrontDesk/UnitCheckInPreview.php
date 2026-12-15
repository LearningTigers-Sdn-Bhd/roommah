<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Actions\FrontDesk\UnitStayResult;
use App\Data\FrontDesk\EndedStayCheckInData;
use App\Data\FrontDesk\UnitCheckInPreviewData;
use App\Enums\FrontDesk\CheckInRoomState;
use App\Enums\Reservations\StayType;
use App\Enums\Staff\PermissionEnum;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Guests\CountryOptions;
use Carbon\CarbonImmutable;

/**
 * Read-only preview for checking in a single unit.
 */
final class UnitCheckInPreview
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private StayDay $stayDay,
        private EndedStayCheckIn $endedStayCheckIn,
        private AuditPendingNotice $auditPendingNotice,
        private CheckInCollection $checkInCollection,
        private CheckInGuards $guards,
        private CountryOptions $countryOptions,
        private FrontDeskRefusals $refusals,
    ) {}

    public function forUnit(ReservationUnit $unit, User $user): UnitCheckInPreviewData
    {
        $property = $unit->property()->with('settings')->firstOrFail();
        $businessDate = $this->currentBusinessDate->date($property);

        if ($businessDate === null) {
            return UnitCheckInPreviewData::refused($this->refusals->message(UnitStayResult::REFUSAL_NO_BUSINESS_DATE));
        }

        $isEndedStay = $this->endedStayCheckIn->isOffered($unit, $businessDate);
        $room = $this->resolveRoomLabel($unit, $businessDate, $isEndedStay);
        $cardRequired = $this->guards->cardRequired($property);
        $needsNationality = $this->guards->needsNationality($unit);
        $company = $unit->reservation()->with('company')->firstOrFail()->company;
        $collection = $user->can(PermissionEnum::PaymentRecord->value) ? $this->checkInCollection->for($unit) : null;

        return new UnitCheckInPreviewData(
            room: $room,
            roomState: match (true) {
                $room !== null => CheckInRoomState::Assigned,
                (bool) $property->settings?->auto_assign_rooms => CheckInRoomState::Auto,
                default => CheckInRoomState::None,
            },
            cardsMissing: $cardRequired ? $this->guards->missingCards($unit, $property) : 0,
            cardRequired: $cardRequired,
            canCheckInWithoutCard: $user->can(PermissionEnum::FrontDeskCheckInWithoutCard->value),
            needsNationality: $needsNationality,
            countries: $needsNationality ? $this->countryOptions->options() : [],
            creditExceeded: $this->guards->creditExceeded($company),
            canOverrideCredit: $user->can(PermissionEnum::CompanyCreditOverride->value),
            collection: $collection === null || $collection->isEmpty() ? null : $collection,
            error: null,
            auditPending: $this->auditPendingNotice->block(
                $property,
                $this->stayDay->forCheckIn($unit, $businessDate)->gt($businessDate)
                    ? (string) __('That\'s fine. Tonight\'s night audit charges :date.', ['date' => $businessDate->addDay()->format('j M')])
                    : null,
            ),
            endedStay: $isEndedStay ? $this->endedStayData($unit, $user, $businessDate) : null,
        );
    }

    private function resolveRoomLabel(ReservationUnit $unit, CarbonImmutable $businessDate, bool $isEndedStay): ?string
    {
        if ($unit->stay_type === StayType::DayUse) {
            return $unit->dayUse()->with('room')->first()?->room->number;
        }

        $night = $isEndedStay ? $this->endedStayCheckIn->lastNight($unit) : $this->stayDay->forCheckIn($unit, $businessDate);
        $tonight = $unit->nights()->with(['room', 'bed'])->whereDate('date', $night->toDateString())->first();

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
}
