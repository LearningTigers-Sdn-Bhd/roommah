<?php

declare(strict_types=1);

namespace App\Actions\SelfCheckIn;

use App\Actions\FrontDesk\AutoAssignRooms;
use App\Actions\FrontDesk\CheckInUnit;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\RoomType;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\StayDay;
use App\Services\SelfCheckIn\ArrivalEligibility;
use App\Services\SelfCheckIn\ReadyArrivalRoom;
use App\Services\SelfCheckIn\StayAccess;
use Illuminate\Support\Facades\DB;

final class CheckInGuestStay
{
    public function __construct(
        private StayAccess $access,
        private ArrivalEligibility $eligibility,
        private CurrentBusinessDate $businessDate,
        private StayDay $stayDay,
        private ReadyArrivalRoom $readyRoom,
        private AutoAssignRooms $assign,
        private CheckInUnit $checkIn,
    ) {}

    public function __invoke(Property $property, int $grantId): void
    {
        DB::transaction(function () use ($property, $grantId): void {
            $unit = $this->access->resolve($property, $grantId, forUpdate: true);
            if ($unit === null) {
                throw ActionRefused::because(__('Stay access unavailable.'), 'stay_access_unavailable', 404);
            }
            if ($unit->status === UnitStatus::CheckedIn) {
                return;
            }

            RoomType::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($unit->room_type_id);
            $reason = $this->eligibility->refusal($unit, forUpdate: true);
            if ($reason !== null) {
                throw ActionRefused::because(self::message($reason), $reason, 409);
            }

            $this->secureRoom($property, $unit);
            $result = ($this->checkIn)(null, $unit);
            if ($result->refusal !== null) {
                $reason = match ($result->refusal) {
                    'card_missing' => 'registration_card_required',
                    'nationality_required' => 'nationality_required',
                    'arrival_not_reached' => 'arrival_too_early',
                    'stay_ended' => 'arrival_too_late',
                    'no_business_date' => 'business_date_closed',
                    'no_room_assigned' => 'room_not_ready',
                    default => 'assistance_required',
                };
                throw ActionRefused::because(self::message($reason), $reason, 409);
            }

            activity()->performedOn($unit)->event('self-check-in.checked-in')
                ->tap(static function (Activity $activity) use ($unit): void {
                    $activity->property_id = $unit->property_id;
                })->log('Guest checked in online');
        }, attempts: 3);
    }

    private function secureRoom(Property $property, ReservationUnit $unit): void
    {
        $property->loadMissing('settings');
        $date = $this->businessDate->date($property);
        if ($date === null) {
            throw ActionRefused::because(self::message('business_date_closed'), 'business_date_closed', 409);
        }

        $day = $this->stayDay->forCheckIn($unit, $date);
        $assignment = $this->readyRoom->assignment($unit, $day);
        if ($assignment['room'] === null && $assignment['bed'] === null && $unit->stay_type === StayType::Overnight
            && $property->settings?->auto_assign_rooms && ! ($this->assign)(null, $unit, readyOnly: true)->isRefused()) {
            $assignment = $this->readyRoom->assignment($unit, $day);
        }

        if (! $this->readyRoom->isReady($unit, $day, $assignment, lock: true)) {
            throw ActionRefused::because(self::message('room_not_ready'), 'room_not_ready', 409);
        }
    }

    private static function message(string $reason): string
    {
        return match ($reason) {
            'arrival_too_early' => __('Your check-in window has not opened. Try again at your arrival time.'),
            'arrival_too_late' => __('Your check-in window has ended. Ask the front desk for help.'),
            'business_date_closed' => __('Check-in is temporarily closed. Ask the front desk for help.'),
            'registration_card_required' => __('Complete the required registration cards or ask the front desk for help.'),
            'identity_required' => __('Complete guest identification before checking in.'),
            'nationality_required' => __('Add your nationality before checking in.'),
            'payment_required' => __('Pay the outstanding arrival amount before checking in.'),
            'room_not_ready' => __('Your room is not ready. Ask the front desk or try again later.'),
            default => __('This stay needs assistance. Ask the front desk to check you in.'),
        };
    }
}
