<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Data\FrontDesk\GroupCheckOutMasterData;
use App\Data\FrontDesk\GroupCheckOutPreviewData;
use App\Data\FrontDesk\GroupCheckOutRow;
use App\Data\FrontDesk\GroupCheckOutRowData;
use App\Data\FrontDesk\GroupCheckOutSummaryData;
use App\Data\FrontDesk\OnePaymentData;
use App\Enums\Folio\FolioStatus;
use App\Enums\Staff\PermissionEnum;
use App\Models\Folio\Folio;
use App\Models\Payments\Payment;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Folio\Contracts\FolioLock;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Pure read-only preview for group check-out: classifies every unit, computes live balances
 * (including pending nights), eligible actions, Master/ThirdParty open folios, and summary totals.
 */
final class GroupCheckOutPreview
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private GroupCheckOutClassifier $classifier,
        private GroupCheckOutSummaryBuilder $summaryBuilder,
        private CheckOutSettlement $checkOutSettlement,
        private CheckOutRefundPool $refundPool,
        private IncomingScheduledCharges $incomingScheduledCharges,
        private PendingNightQuote $pendingNightQuote,
        private AuditPendingNotice $auditPendingNotice,
    ) {}

    /**
     * @param  list<GroupCheckOutRow>|null  $choices
     */
    public function forReservation(
        Reservation $reservation,
        User $user,
        ?array $choices = null,
        ?OnePaymentData $onePayment = null,
        ?FolioLock $folioLock = null,
    ): GroupCheckOutPreviewData {
        $property = $reservation->property()->with('settings')->firstOrFail();
        $businessDate = $this->currentBusinessDate->date($property);
        $methods = $this->summaryBuilder->paymentMethods($reservation->property_id);
        $emptySummary = new GroupCheckOutSummaryData('0.00', '0.00', '0.00', 0, 0, null, null);

        if ($businessDate === null) {
            return new GroupCheckOutPreviewData([], [], [], null, $emptySummary, $methods['data'], (string) __('This property has no open business date yet.'));
        }

        $master = $this->summaryBuilder->openMaster($reservation);
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');
        $units = $reservation->units()->with(['guests.guest', 'roomType', 'property'])->orderBy('id')->get();
        $names = $this->incomingScheduledCharges->unitNames($reservation->property_id, array_values(array_map(intval(...), $units->modelKeys())));
        $rows = [];
        $nothing = ['out' => [], 'cancelled' => []];

        foreach ($units as $unit) {
            $row = $this->buildRow($unit, $user, $businessDate, $master, $timeZone, $names, $methods, $nothing, $folioLock);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        usort($rows, static fn (GroupCheckOutRowData $a, GroupCheckOutRowData $b): int => [
            match ($a->group) {
                'ready' => 0,
                'money' => 1,
                'later' => 2,
                default => 3,
            },
            $a->unitId,
        ] <=> [
            match ($b->group) {
                'ready' => 0,
                'money' => 1,
                'later' => 2,
                default => 3,
            },
            $b->unitId,
        ]);

        $masterData = $master === null ? null : $this->summaryBuilder->masterData($master, $reservation);
        $hasPending = collect($rows)->contains(static fn (GroupCheckOutRowData $row): bool => $row->pendingLines !== []);

        return new GroupCheckOutPreviewData(
            rows: $rows,
            alreadyOut: $nothing['out'],
            alreadyCancelled: $nothing['cancelled'],
            master: $masterData,
            summary: $this->summaryBuilder->summarize($rows, $choices, $onePayment, $masterData),
            paymentMethods: $methods['data'],
            error: null,
            auditPending: $this->auditPendingNotice->block(
                $property,
                $hasPending ? (string) __('Last night (:date) is added to the bill of each room checking out now. The night audit will skip it.', ['date' => $businessDate->format('j M')]) : null,
            ),
            openFolios: $this->summaryBuilder->openFolios($reservation, $user),
        );
    }

    public function masterLine(Reservation $reservation): ?GroupCheckOutMasterData
    {
        $master = $this->summaryBuilder->openMaster($reservation);

        return $master === null ? null : $this->summaryBuilder->masterData($master, $reservation);
    }

    /**
     * @param  array<int, string>  $names
     * @param  array{data: list<array{id: int, name: string, type: string, requires_reference: bool}>, first: int|null}  $methods
     * @param  array{out: list<string>, cancelled: list<string>}  $nothing
     */
    private function buildRow(
        ReservationUnit $unit,
        User $user,
        CarbonImmutable $businessDate,
        ?Folio $master,
        string $timeZone,
        array $names,
        array $methods,
        array &$nothing,
        ?FolioLock $folioLock,
    ): ?GroupCheckOutRowData {
        $kind = $this->classifier->kind($unit, $businessDate);
        $folios = $this->checkOutSettlement->folios($unit);
        $pendingLines = $kind === GroupCheckOutClassifier::KIND_READY ? $this->pendingNightQuote->lines($unit, $businessDate) : [];
        $pending = $this->pendingNightQuote->total($pendingLines);
        $balance = $this->checkOutSettlement->balance($folios)->plus($pending);
        $hasMoney = ! $balance->isZero();

        if (! $hasMoney && ($kind === GroupCheckOutClassifier::KIND_OUT || $kind === GroupCheckOutClassifier::KIND_CANCELLED)) {
            $nothing[$kind === GroupCheckOutClassifier::KIND_OUT ? 'out' : 'cancelled'][] = $names[$unit->id] ?? $unit->roomType->name;

            return null;
        }

        $selectable = GroupCheckOutClassifier::selectable($kind);
        $openFolio = $folios->first(static fn (Folio $folio): bool => $folio->status === FolioStatus::Open);
        $closedFolio = $folios->first(static fn (Folio $folio): bool => $folio->status === FolioStatus::Closed);
        $hasOpenFolio = $openFolio !== null || ($pendingLines !== [] && $closedFolio === null);
        $folioClosed = $selectable && $hasMoney && ! $hasOpenFolio;
        $actionable = $selectable && $hasOpenFolio;
        $incoming = $kind === GroupCheckOutClassifier::KIND_CHARGED_ELSEWHERE ? $this->checkOutSettlement->incomingScheduled($unit, $folios) : [];
        $held = $this->refundPool->heldPayments($folios);
        $heldTotal = $held->reduce(fn (BigDecimal $sum, Payment $p): BigDecimal => $sum->plus($this->refundPool->refundable($p)), BigDecimal::zero());
        $credit = $balance->isNegative() ? $balance->negated() : BigDecimal::zero();
        $moveAmount = $this->classifier->movableTotal($folios)->plus($pending);
        $canRefund = $user->can(PermissionEnum::PaymentRefund->value);
        $canMove = $actionable && $balance->isPositive() && $master !== null && $user->can(PermissionEnum::FolioTransfer->value)
            && ($this->checkOutSettlement->movableLines($folios)->isNotEmpty() || $pendingLines !== [])
            && ! $this->refundPool->holdsUnrefundable($folios)
            && ($held->isEmpty() || $canRefund);

        $choices = array_values(array_filter([
            $actionable && $balance->isPositive() && $user->can(PermissionEnum::PaymentRecord->value) ? 'collect' : null,
            $canMove ? 'move' : null,
            $actionable && $balance->isNegative() && $heldTotal->isPositive() && $canRefund ? 'refund' : null,
        ]));

        $guestName = $user->can(PermissionEnum::GuestsView->value)
            ? $unit->guests->firstWhere('is_primary', true)?->guest?->full_name
            : null;
        $lastMethod = Payment::query()->where('property_id', $unit->property_id)->whereIn('folio_id', $folios->modelKeys())->whereNull('refund_of_id')->latest('id')->value('payment_method_id');
        $methodIds = array_column($methods['data'], 'id');

        return new GroupCheckOutRowData(
            unitId: $unit->id,
            label: $names[$unit->id] ?? $unit->roomType->name,
            guestName: $guestName,
            status: $unit->status->value,
            group: match ($kind) {
                GroupCheckOutClassifier::KIND_READY => 'ready',
                GroupCheckOutClassifier::KIND_OUT, GroupCheckOutClassifier::KIND_CANCELLED => 'money',
                GroupCheckOutClassifier::KIND_DEPARTS_LATER => 'later',
                default => 'blocked',
            },
            kind: $kind,
            ticked: $selectable && ($kind === GroupCheckOutClassifier::KIND_READY || ($hasMoney && $hasOpenFolio)),
            selectable: $selectable,
            note: $this->rowNote($kind, $unit, $businessDate, $incoming, $folioClosed),
            departureDate: $unit->departure_date->toDateString(),
            checkedOutDate: $kind === GroupCheckOutClassifier::KIND_OUT ? $unit->checked_out_at?->setTimezone($timeZone)->toDateString() : null,
            balance: (string) $balance->toScale(2),
            collectAmount: (string) ($balance->isPositive() ? $balance : BigDecimal::zero())->toScale(2),
            refundAmount: (string) ($credit->isLessThan($heldTotal) ? $credit : $heldTotal)->toScale(2),
            moveAmount: (string) $moveAmount->toScale(2),
            refundOnMove: (string) $heldTotal->toScale(2),
            choices: $choices,
            defaultChoice: $choices[0] ?? null,
            defaultMethodId: $lastMethod !== null && in_array((int) $lastMethod, $methodIds, true) ? (int) $lastMethod : $methods['first'],
            incomingScheduled: $incoming,
            folioClosed: $folioClosed,
            closedFolioId: $folioClosed ? $closedFolio?->id : null,
            canReopenFolio: $folioClosed && $closedFolio !== null && $user->can(PermissionEnum::FolioReopen->value) && ($folioLock?->lockReason($closedFolio) === null),
            canMoveScheduled: $kind === GroupCheckOutClassifier::KIND_CHARGED_ELSEWHERE && $user->can(PermissionEnum::FolioTransfer->value),
            pendingLines: $pendingLines,
            pendingTotal: (string) $pending->toScale(2),
        );
    }

    /**
     * @param  list<string>  $incoming
     */
    private function rowNote(string $kind, ReservationUnit $unit, CarbonImmutable $businessDate, array $incoming, bool $folioClosed): ?string
    {
        return match ($kind) {
            GroupCheckOutClassifier::KIND_DEPARTS_LATER => (string) __('Departs :date', ['date' => $unit->departure_date->format('j M')]),
            GroupCheckOutClassifier::KIND_CHARGED_ELSEWHERE => IncomingScheduledCharges::message($incoming),
            GroupCheckOutClassifier::KIND_NOT_ARRIVED => (string) __('Not checked in: Cancel or mark no-show.'),
            GroupCheckOutClassifier::KIND_READY => $this->pendingNightQuote->isOverdue($unit, $businessDate)
                ? (string) __('Due to leave yesterday (:date). If they stayed last night, check this room out on its own.', ['date' => $businessDate->format('j M')])
                : ($folioClosed ? (string) __('Folio closed: reopen it to settle.') : null),
            default => $folioClosed ? (string) __('Folio closed: reopen it to settle.') : null,
        };
    }
}
