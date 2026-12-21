<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Actions\NightAudit\RecordAuditException;
use App\Data\NightAudit\ReadinessEntry;
use App\Data\NightAudit\ReadinessGroup;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\NightAudit\AuditCheck;
use App\Enums\NightAudit\AuditExceptionType;
use App\Enums\NightAudit\AuditFix;
use App\Enums\Property\MissedArrivalPolicy;
use App\Enums\Property\OverdueDeparturePolicy;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\PermissionEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Folio\FolioRefusals;
use App\Services\FrontDesk\UnitPolicyFeeQuote;
use Brick\Math\BigDecimal;

final class AuditReadiness
{
    public function __construct(
        private AuditUnits $units,
        private ReadinessFolios $folios,
        private AuditExceptions $exceptions,
        private AuditGate $gate,
        private FolioRefusals $refusals,
        private UnitPolicyFeeQuote $policyFeeQuote,
        private ReadinessFacilities $facilities,
        private PackageNightRespread $respread,
    ) {}

    /** @return list<ReadinessGroup> */
    public function groups(Property $property, BusinessDate $date, User $actor): array
    {
        if ($date->property_id !== $property->id || ! $this->gate->allows($property, $actor, PermissionEnum::NightAuditRun)) {
            return [];
        }

        $canManage = $date->status === BusinessDateStatus::Open && $this->gate->allows($property, $actor, PermissionEnum::ReservationsManage);
        $canOpen = $this->gate->allows($property, $actor, PermissionEnum::ReservationsView);
        $canCheckIn = $canOpen && $this->gate->allows($property, $actor, PermissionEnum::FrontDeskCheckIn);
        $canCheckOut = $canOpen && $this->gate->allows($property, $actor, PermissionEnum::FrontDeskCheckOut);
        $open = $canOpen ? ['open_reservation'] : [];
        $id = $property->id;
        $day = $date->date;
        $settings = $property->loadMissing('settings')->settings;
        $groups = [];

        foreach ([
            [AuditCheck::InHouseWithoutRoom, $this->units->missingAssignment($id, $day)],
            [AuditCheck::ArrivalNotCheckedIn, $this->units->missedArrivals($id, $day)],
            [AuditCheck::DepartureNotCheckedOut, $this->units->overdueDepartures($id, $day)],
        ] as [$check, $query]) {
            $entries = [];
            $totals = [];
            $policy = $canManage && $check === AuditCheck::ArrivalNotCheckedIn
                ? RoomRevenuePolicy::query()->where('property_id', $id)->where('code', SystemTransactionCode::NoShowRevenue->value)->first()
                : null;
            if ($check !== AuditCheck::InHouseWithoutRoom) {
                $query->with('dayUse:reservation_unit_id,starts_at,ends_at,amount');
            }
            if ($policy !== null) {
                $query->with('nights:reservation_unit_id,date,amount');
            }
            foreach ($query->orderBy('id')->get(['id', 'reservation_id', 'stay_type', 'arrival_date', 'departure_date']) as $unit) {
                $actions = $open;
                $fee = null;
                if ($policy !== null && $settings !== null) {
                    $fee = $this->policyFeeQuote->calculateLoaded($policy, $unit, $day, $settings->currency)->amount->getAmount();
                    $totals[$unit->reservation_id] = ($totals[$unit->reservation_id] ?? BigDecimal::zero())->plus($fee);
                }
                if ($canManage) {
                    $fix = match ($check) {
                        AuditCheck::InHouseWithoutRoom => AuditFix::Assign,
                        AuditCheck::ArrivalNotCheckedIn => AuditFix::NoShow,
                        default => $unit->stay_type === StayType::Overnight && $unit->departure_date->equalTo($day) ? AuditFix::ExtendOneNight : null,
                    };
                    if ($fix !== null) {
                        $actions[] = $fix->value;
                    }
                }
                if ($check === AuditCheck::ArrivalNotCheckedIn && $canCheckIn) {
                    $actions[] = 'check-in';
                } elseif ($check === AuditCheck::DepartureNotCheckedOut && $canCheckOut) {
                    $actions[] = 'check-out';
                }

                $entries[$unit->reservation_id][] = new ReadinessEntry(
                    label: __('Unit :id', ['id' => $unit->id]),
                    detail: $this->unitDetail($check, $unit),
                    allowed_actions: $actions,
                    reservation_unit_id: $unit->id,
                    no_show_fee: $fee === null ? null : (string) $fee,
                );
            }
            foreach ($entries as $reservationId => $items) {
                $actions = [];
                foreach ($items as $entry) {
                    foreach ($entry->allowed_actions as $action) {
                        $actions[$action] = $action;
                    }
                }
                $detail = count($items) === 1 ? $items[0]->detail : trans_choice('{1} :count unit|[2,*] :count units', count($items));
                $groups[] = new ReadinessGroup(
                    $check,
                    $reservationId,
                    $detail,
                    $items,
                    array_values($actions),
                    currency: isset($totals[$reservationId]) ? $settings->currency : null,
                    advice: match ($check) {
                        AuditCheck::InHouseWithoutRoom => __('Assign rooms or beds before running a normal night audit.'),
                        AuditCheck::ArrivalNotCheckedIn => $settings?->missed_arrival_policy === MissedArrivalPolicy::MarkNoShow
                            ? __('The audit marks these units no-show and applies the configured fee.')
                            : __('The audit keeps these units as expected arrivals and does not charge them.'),
                        default => $settings?->overdue_departure_policy === OverdueDeparturePolicy::ExtendOneNight
                            ? __('The audit tries to extend overnight stays departing on this business date. Day use and earlier departures still need check-out.')
                            : __('The audit does not extend these stays. Complete check-out later.'),
                    },
                    no_show_fee: isset($totals[$reservationId]) ? (string) $totals[$reservationId] : null,
                );
            }
        }

        array_push($groups, ...$this->folios->groups($property, $canOpen));
        array_push($groups, ...$this->facilities->groups($property, $day, $open));
        $entries = [];
        $units = [];
        foreach ($this->exceptions->carried($id, $day)
            ->with(['unit:id,property_id,reservation_id,status', 'audit:id,business_date_id', 'audit.businessDate:id,date'])
            ->orderBy('id')->get(['id', 'reservation_unit_id', 'night_audit_id', 'type', 'message']) as $exception) {
            $unit = $exception->unit;
            $reservationId = $unit->reservation_id;
            $actions = [...$open, 'dismiss'];
            if ($canManage && $exception->type === AuditExceptionType::RoomCharge
                && in_array($unit->status, [UnitStatus::CheckedIn, UnitStatus::CheckedOut], true)) {
                // A package night priced below its inclusions cannot be retried until it is repriced.
                $actions[] = $this->respread->appliesTo($exception) ? 'fix-price' : 'retry';
            }

            $code = RecordAuditException::safeCode($exception->message);
            $label = match ($exception->type) {
                AuditExceptionType::MissedArrival => __('Missed arrival'),
                AuditExceptionType::OverdueDeparture => __('Overdue departure'),
                AuditExceptionType::RoomCharge => __('Room charge'),
                AuditExceptionType::AddOn => __('Scheduled add-on'),
                AuditExceptionType::Facility => __('Facility booking'),
                AuditExceptionType::UnexpectedError => __('Audit exception'),
            };
            $entries[$reservationId][] = new ReadinessEntry(
                label: $label,
                detail: $this->exceptionDetail($code),
                allowed_actions: $actions,
                reservation_unit_id: $unit->id,
                exception_id: $exception->id,
                audit_date: $exception->audit->businessDate->date->toDateString(),
                exception_code: $code,
            );
            $units[$reservationId][$unit->id] = true;
        }
        foreach ($entries as $reservationId => $items) {
            $issueCount = count($items);
            $unitCount = count($units[$reservationId]);
            $detail = match (true) {
                $issueCount === 1 => $items[0]->detail,
                $unitCount === 1 => __(':count issues', ['count' => $issueCount]),
                default => __(':issues issues on :units units', ['issues' => $issueCount, 'units' => $unitCount]),
            };
            $groups[] = new ReadinessGroup(AuditCheck::CarriedException, $reservationId, $detail, $items, $issueCount === 1 ? $items[0]->allowed_actions : $open);
        }

        return $groups;
    }

    private function unitDetail(AuditCheck $check, ReservationUnit $unit): string
    {
        if ($check !== AuditCheck::InHouseWithoutRoom && $unit->stay_type === StayType::DayUse && $unit->dayUse !== null) {
            $end = substr($unit->dayUse->ends_at, 0, 5);

            return $check === AuditCheck::DepartureNotCheckedOut
                ? __('Day use · ended :time', ['time' => $end])
                : __('Day use · :start–:end', ['start' => substr($unit->dayUse->starts_at, 0, 5), 'end' => $end]);
        }

        return $unit->arrival_date->format('j M').' – '.$unit->departure_date->format('j M');
    }

    private function exceptionDetail(string $code): string
    {
        return match ($code) {
            'day_use_not_extended' => __('A day use is never extended. Check the guest out.'),
            'overdue_departure_blocked' => __('The guest is past the departure date and your policy blocks extending.'),
            'departure_date_passed' => __('The guest is more than a day past the departure date.'),
            'not_available' => __('No room or bed is free for the extra night.'),
            'rate_missing' => __('There is no rate for the extra night.'),
            'restricted' => __('A rate restriction stops the extra night.'),
            'policy_not_found' => __('There is no no-show policy to charge.'),
            'night_before_go_live' => __('This night belongs to the old system and cannot be charged here.'),
            'night_not_found' => __('No scheduled night exists for this stay on the audited date.'),
            'facility_booking_tentative' => __('The facility booking is still Tentative, so it was not charged.'),
            'folio_not_open' => __('The folio was closed, so the facility could not be charged.'),
            'exceeds_night_amount' => __('The night price is less than its inclusions, so it could not be split.'),
            default => $this->refusals->message($code, __('The audit could not finish this item. Review the reservation before trying again.')),
        };
    }
}
