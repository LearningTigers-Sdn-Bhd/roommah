<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Actions\Folio\PostRoomCharges;
use App\Actions\Folio\PostScheduledAddOns;
use App\Actions\FrontDesk\ExtendStay;
use App\Actions\FrontDesk\MarkNoShow;
use App\Enums\NightAudit\AuditExceptionType;
use App\Enums\NightAudit\AuditStep;
use App\Enums\Property\MissedArrivalPolicy;
use App\Enums\Property\OverdueDeparturePolicy;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Models\NightAudit\NightAudit;
use App\Models\NightAudit\NightAuditStep;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Rooms\RoomType;
use App\Services\Folio\NightInclusions;
use App\Services\NightAudit\AuditOwnership;
use App\Services\NightAudit\AuditUnits;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

final class RunAuditSteps
{
    public function __construct(
        private AuditUnits $units,
        private MarkNoShow $markNoShow,
        private ExtendStay $extendStay,
        private PostRoomCharges $postRoomCharges,
        private PostScheduledAddOns $postAddOns,
        private PostAuditFacilityCharges $postFacilityCharges,
        private RecordAuditException $recordException,
    ) {}

    public function __invoke(NightAudit $audit, AuditOwnership $owner, NightAuditStep $step, CarbonImmutable $date): void
    {
        $settings = $audit->property->settings ?? throw new LogicException('Property settings missing.');
        $propertyId = $audit->property_id;
        $rules = $step->step === AuditStep::PostRoomCharges ? NightInclusions::load($audit->property) : null;

        match ($step->step) {
            AuditStep::ResolveMissedArrivals => $settings->missed_arrival_policy === MissedArrivalPolicy::MarkNoShow
                ? $this->forUnits($audit, $owner, $step, $this->units->missedArrivals($propertyId, $date), AuditExceptionType::MissedArrival,
                    fn (ReservationUnit $unit): ?string => ($this->markNoShow)(null, $unit, audit: $owner)->refusal)
                : null,
            AuditStep::ResolveOverdueDepartures => $this->forUnits($audit, $owner, $step, $this->units->overdueDepartures($propertyId, $date), AuditExceptionType::OverdueDeparture,
                fn (ReservationUnit $unit): ?string => $this->extend($unit, $owner, $date, $settings->overdue_departure_policy)),
            AuditStep::PostRoomCharges => $this->forUnits($audit, $owner, $step, $this->units->chargeableNights($propertyId, $date), AuditExceptionType::RoomCharge,
                fn (ReservationUnit $unit): ?string => ($this->postRoomCharges)(null, $unit, $date, audit: $owner, rules: $rules)->refusal),
            AuditStep::PostScheduledAddOns => $this->addOns($audit, $owner, $step, $date),
            AuditStep::PostFacilityCharges => ($this->postFacilityCharges)($audit, $owner, $step, $date),
            default => throw new LogicException('Not an item processing step.'),
        };
    }

    private function extend(ReservationUnit $unit, AuditOwnership $owner, CarbonImmutable $date, OverdueDeparturePolicy $policy): ?string
    {
        return match (true) {
            $unit->stay_type === StayType::DayUse => 'day_use_not_extended',
            $policy === OverdueDeparturePolicy::Block => 'overdue_departure_blocked',
            $unit->departure_date->toDateString() < $date->toDateString() => 'departure_date_passed',
            default => $this->extendWithAssignment($unit, $owner, $date),
        };
    }

    private function extendWithAssignment(ReservationUnit $unit, AuditOwnership $owner, CarbonImmutable $date): ?string
    {
        $result = ($this->extendStay)(null, $unit, $date->addDay(), audit: $owner);

        if ($result->unassignedNights > 0 || ($result->unit !== null && $result->unit->nights()
            ->where('date', $date->toDateString())->whereNull('room_id')->whereNull('bed_id')->exists())) {
            throw ActionRefused::because(__('Assign available inventory before extending the stay.'), 'not_available');
        }

        return $result->refusal;
    }

    /**
     * @param  Builder<ReservationUnit>  $candidates
     * @param  Closure(ReservationUnit): ?string  $process
     */
    private function forUnits(NightAudit $audit, AuditOwnership $owner, NightAuditStep $step, Builder $candidates, AuditExceptionType $type, Closure $process): void
    {
        foreach ((clone $candidates)->where('id', '>', $step->cursor_id ?? 0)->lazyById(100, 'id') as $candidate) {
            DB::transaction(function () use ($audit, $owner, $step, $candidates, $type, $process, $candidate): void {
                $unit = (clone $candidates)->lockForUpdate()->find($candidate->id);
                if ($unit !== null && $step->step === AuditStep::ResolveOverdueDepartures) {
                    RoomType::query()->where('property_id', $audit->property_id)->lockForUpdate()->findOrFail($unit->room_type_id);
                }
                $owner->lockForAudit($audit);

                if ($unit !== null) {
                    $this->process($audit, $step, $type, $unit, fn (): ?string => $process($unit));
                }

                $step->update(['cursor_id' => $candidate->id]);
            });
        }
    }

    private function addOns(NightAudit $audit, AuditOwnership $owner, NightAuditStep $step, CarbonImmutable $date): void
    {
        $query = UnitAddOn::query()->where('service_date', $date->toDateString())->whereNull('folio_line_id')
            ->whereHas('reservationUnit', static fn ($units) => $units->where('property_id', $audit->property_id)->where('status', UnitStatus::CheckedIn->value));

        foreach ($query->where('id', '>', $step->cursor_id ?? 0)->lazyById(100) as $addOn) {
            DB::transaction(function () use ($audit, $owner, $step, $date, $addOn): void {
                $unit = ReservationUnit::query()->where('property_id', $audit->property_id)->lockForUpdate()->find($addOn->reservation_unit_id);
                $owner->lockDate($audit->property_id);

                if ($unit !== null && $unit->status === UnitStatus::CheckedIn && $unit->addOns()->whereKey($addOn->id)
                    ->where('service_date', $date->toDateString())->whereNull('folio_line_id')->exists()) {
                    $this->process($audit, $step, AuditExceptionType::AddOn, $unit,
                        fn (): ?string => $this->postAddOns->post(null, $audit->property, $addOn->id, $date, audit: $owner)->refusal, $addOn->id);
                }

                $step->update(['cursor_id' => $addOn->id]);
            });
        }
    }

    /** @param Closure(): ?string $work */
    private function process(NightAudit $audit, NightAuditStep $step, AuditExceptionType $type, ReservationUnit $unit, Closure $work, ?int $addOnId = null): void
    {
        try {
            $refusal = DB::transaction($work);
        } catch (ActionRefused $exception) {
            if ($exception->errorCode === 'stale_audit' || $exception->status >= 500) {
                throw $exception;
            }

            $refusal = $exception->errorCode;
        }

        if ($refusal === null) {
            $step->processed_count++;

            return;
        }

        ($this->recordException)($audit, $step->step, $type, $refusal, $unit, $addOnId);
        $step->failed_count++;
    }
}
