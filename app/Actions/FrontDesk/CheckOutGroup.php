<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\CloseFolio;
use App\Data\FrontDesk\GroupCheckOutResult;
use App\Data\FrontDesk\GroupCheckOutRow;
use App\Data\FrontDesk\OnePaymentData;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Folio\Folio;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\CheckOutSettlement;
use App\Services\FrontDesk\GroupCheckOutClassifier;
use App\Services\Payments\OnlineRefundLedger;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Atomically checks out and settles multiple units of a reservation in one transaction.
 * Locks reservation, units, and folios in deterministic ID order; rolls back everything on any refusal.
 */
final class CheckOutGroup
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private GroupCheckOutClassifier $classifier,
        private CheckOutSettlement $checkOutSettlement,
        private PostPendingNight $postPendingNight,
        private GroupCheckOutRowSettler $rowSettler,
        private GroupCheckOutOnePayment $onePaymentExecutor,
        private CheckOutUnit $checkOutUnit,
        private CloseFolio $closeFolio,
        private OnlineRefundLedger $onlineRefundLedger,
    ) {}

    /**
     * @param  list<GroupCheckOutRow>  $rows
     */
    public function __invoke(
        User $actor,
        Reservation $reservation,
        array $rows,
        ?OnePaymentData $onePayment = null,
        bool $settleMaster = false,
    ): GroupCheckOutResult {
        if ($settleMaster) {
            return GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_CITY_LEDGER_DEFERRED);
        }

        if ($rows === []) {
            return GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_NOTHING_SELECTED);
        }

        $unitIds = array_map(static fn (GroupCheckOutRow $row): int => $row->unitId, $rows);

        if (count($unitIds) !== count(array_unique($unitIds))) {
            return GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_DUPLICATE_UNIT);
        }

        foreach ($rows as $row) {
            $chosen = ($row->collect !== null ? 1 : 0) + ($row->refundAmount !== null ? 1 : 0) + ($row->addToMaster ? 1 : 0);

            if ($chosen > 1) {
                return GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_INCOMPATIBLE_CHOICES, $row->unitId);
            }
        }

        try {
            return DB::transaction(fn (): GroupCheckOutResult => $this->run($actor, $reservation, $rows, $onePayment));
        } catch (GroupCheckOutRefused $refused) {
            return $refused->result;
        }
    }

    /**
     * @param  list<GroupCheckOutRow>  $rows
     */
    private function run(User $actor, Reservation $reservation, array $rows, ?OnePaymentData $onePayment): GroupCheckOutResult
    {
        $lockedReservation = Reservation::query()
            ->where('property_id', $reservation->property_id)
            ->lockForUpdate()
            ->findOrFail($reservation->id);

        $property = $lockedReservation->property()->with('settings')->firstOrFail();
        $businessDate = $this->currentBusinessDate->date($property);

        if ($businessDate === null) {
            return GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_NO_BUSINESS_DATE);
        }

        $unitIds = array_map(static fn (GroupCheckOutRow $r): int => $r->unitId, $rows);
        sort($unitIds);

        /** @var Collection<int, ReservationUnit> $units */
        $units = ReservationUnit::query()
            ->where('property_id', $lockedReservation->property_id)
            ->where('reservation_id', $lockedReservation->id)
            ->whereIn('id', $unitIds)
            ->with('property')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($units->count() !== count($unitIds)) {
            return GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_UNIT_NOT_IN_RESERVATION);
        }

        // Lock all reservation folios in deterministic ID order to prevent deadlocks.
        $folios = Folio::query()
            ->where('property_id', $lockedReservation->property_id)
            ->where('reservation_id', $lockedReservation->id)
            ->where('status', '!=', FolioStatus::Voided->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $master = $folios->first(static fn (Folio $f): bool => $f->type === FolioType::Master && $f->status === FolioStatus::Open);

        foreach ($rows as $row) {
            /** @var ReservationUnit $unit */
            $unit = $units->get($row->unitId);
            $kind = $this->classifier->kind($unit, $businessDate);

            if (! GroupCheckOutClassifier::selectable($kind)) {
                throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_ROW_NOT_ELIGIBLE, $unit->id));
            }

            if ($kind === GroupCheckOutClassifier::KIND_READY) {
                ($this->postPendingNight)($actor, $unit);
            }
        }

        $paymentIds = [];
        $collected = BigDecimal::zero();
        $refunded = BigDecimal::zero();
        $moved = BigDecimal::zero();
        $allReplayed = false;

        if ($onePayment !== null) {
            $collectRows = array_values(array_filter($rows, static fn (GroupCheckOutRow $r): bool => $r->collect !== null));
            $pooled = $this->onePaymentExecutor->execute($actor, $lockedReservation, $collectRows, $units, $onePayment);
            $paymentIds = [...$paymentIds, ...$pooled['paymentIds']];
            $collected = $collected->plus($pooled['collected']);
            $refunded = $refunded->plus($pooled['refunded']);
            $allReplayed = $pooled['replayed'];
        }

        $checkedOutIds = [];
        $settledIds = [];

        foreach ($rows as $row) {
            /** @var ReservationUnit $unit */
            $unit = $units->get($row->unitId);

            if (! ($onePayment !== null && $row->collect !== null)) {
                $settled = $this->rowSettler->settle($actor, $lockedReservation, $unit, $row, $master);
                $paymentIds = [...$paymentIds, ...$settled['paymentIds']];
                $collected = $collected->plus($settled['collected']);
                $refunded = $refunded->plus($settled['refunded']);
                $moved = $moved->plus($settled['moved']);
                $allReplayed = $allReplayed || $settled['replayed'];
            }

            if ($unit->status === UnitStatus::CheckedIn) {
                $out = ($this->checkOutUnit)($actor, $unit);

                if ($out->isRefused()) {
                    throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_CHECK_OUT_FAILED, $unit->id, $out->refusal));
                }

                $checkedOutIds[] = $unit->id;
            } else {
                // Already checked-out or cancelled unit with a late charge/credit: settle and close open zero-balance unit folios without checking out twice.
                $this->closeSettledOpenUnitFolios($actor, $lockedReservation, $unit);
                $settledIds[] = $unit->id;
            }
        }

        sort($paymentIds);

        return GroupCheckOutResult::done(
            checkedOutUnitIds: $checkedOutIds,
            settledUnitIds: $settledIds,
            paymentIds: array_values(array_unique($paymentIds)),
            collectedTotal: (string) $collected->toScale(2),
            refundedTotal: (string) $refunded->toScale(2),
            movedTotal: (string) $moved->toScale(2),
            replayed: $allReplayed,
        );
    }

    private function closeSettledOpenUnitFolios(User $actor, Reservation $reservation, ReservationUnit $unit): void
    {
        $openFolios = $this->checkOutSettlement->folios($unit, lockOpen: true);

        foreach ($openFolios as $folio) {
            if ($this->onlineRefundLedger->pendingOnFolio($folio)->isPositive()) {
                continue;
            }

            if (! $this->checkOutSettlement->settledBalance($folio)->isZero()) {
                throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_CHECK_OUT_FAILED, $unit->id));
            }

            $closed = ($this->closeFolio)($actor, $reservation->property, $reservation, $folio);

            if ($closed->isRefused()) {
                throw new GroupCheckOutRefused(GroupCheckOutResult::refused(GroupCheckOutResult::REFUSAL_CHECK_OUT_FAILED, $unit->id, $closed->refusal));
            }
        }
    }
}
