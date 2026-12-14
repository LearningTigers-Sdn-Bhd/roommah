<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Actions\FrontDesk\AutoAssignRooms;
use App\Actions\FrontDesk\ExtendStay;
use App\Actions\FrontDesk\MarkNoShow;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\NightAudit\AuditFix;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Reservations\StayType;
use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\NightAudit\AuditGate;
use App\Services\NightAudit\AuditUnits;
use Illuminate\Support\Facades\DB;

final class RunAuditFix
{
    public function __construct(
        private AuditGate $gate,
        private AuditUnits $units,
        private CurrentBusinessDate $dates,
        private AutoAssignRooms $autoAssignRooms,
        private MarkNoShow $markNoShow,
        private ExtendStay $extendStay,
    ) {}

    /** @return array{processed:int,refusals:array<int,string>} */
    public function __invoke(Property $property, User $actor, int $reservationId, AuditFix $fix, ?int $unitId = null): array
    {
        $this->gate->authorize($property, AuditTrigger::Manual, $actor, false, null);

        if (! $this->gate->allows($property, $actor, PermissionEnum::ReservationsManage)) {
            throw ActionRefused::because(__('You do not have permission to fix this audit item.'), 'audit_forbidden', 403);
        }

        $reservation = Reservation::query()->where('property_id', $property->id)->findOrFail($reservationId);
        $date = $this->dates->get($property);

        if ($date === null || $date->status !== BusinessDateStatus::Open) {
            throw ActionRefused::because(__('Open a business date before fixing audit items.'), 'no_business_date');
        }

        $candidates = (match ($fix) {
            AuditFix::Assign => $this->units->missingAssignment($property->id, $date->date),
            AuditFix::NoShow => $this->units->missedArrivals($property->id, $date->date),
            AuditFix::ExtendOneNight => $this->units->overdueDepartures($property->id, $date->date),
        })->where('reservation_id', $reservation->id);

        $ids = $unitId === null ? (clone $candidates)->orderBy('id')->pluck('id')->all() : [$unitId];

        return DB::transaction(function () use ($property, $actor, $reservation, $date, $fix, $unitId, $candidates, $ids): array {
            $scope = ReservationUnit::query()->where('property_id', $property->id)->where('reservation_id', $reservation->id);
            $units = ($unitId === null
                ? $scope->whereKey($ids)->orderBy('id')->lockForUpdate()->get()
                : $scope->lockForUpdate()->findOrFail([$unitId]))->keyBy('id');

            // Date changes and assignments lock room types before any ledger date lock.
            if ($fix !== AuditFix::NoShow && $units->isNotEmpty()) {
                RoomType::query()->where('property_id', $property->id)->whereKey($units->pluck('room_type_id')->unique()->all())
                    ->orderBy('id')->lockForUpdate()->get(['id']);
            }

            $open = $property->businessDates()->where('status', BusinessDateStatus::Open->value)
                ->where('date', $date->date->toDateString())->lockForUpdate()->find($date->id);

            if ($open === null) {
                throw ActionRefused::because(__('The business date has changed. Refresh the audit panel.'), 'stale_business_date', 409);
            }

            $eligible = $units->isEmpty() ? [] : $candidates->whereKey($units->modelKeys())->pluck('id')->flip()->all();
            $processed = 0;
            $refusals = [];

            foreach ($ids as $id) {
                $unit = $units->get($id);
                $refusal = match (true) {
                    $unit === null || ! isset($eligible[$id]) => 'stale_audit_item',
                    $fix === AuditFix::Assign => ($this->autoAssignRooms)($actor, $unit)->refusal,
                    $fix === AuditFix::NoShow => ($this->markNoShow)($actor, $unit)->refusal,
                    $unit->stay_type === StayType::DayUse => 'day_use_not_extended',
                    $unit->departure_date->toDateString() !== $open->date->toDateString() => 'departure_date_passed',
                    default => ($this->extendStay)($actor, $unit, $open->date->addDay())->refusal,
                };

                if ($refusal === null) {
                    $processed++;
                } else {
                    $refusals[$id] = RecordAuditException::safeCode($refusal);
                }
            }

            return ['processed' => $processed, 'refusals' => $refusals];
        });
    }
}
