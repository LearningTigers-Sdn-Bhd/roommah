<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Data\FrontDesk\UnitCheckOutPreviewData;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Staff\PermissionEnum;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use Carbon\CarbonImmutable;

/**
 * Read-only check-out preview combining live settlement, pending business-date night, early fee, and overdue flags.
 */
final class UnitCheckOutPreview
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private CheckOutSettlement $settlement,
        private PendingNightQuote $pendingNightQuote,
        private EarlyCheckOutRule $earlyCheckOutRule,
        private UnitPolicyFeeQuote $policyFeeQuote,
        private AuditPendingNotice $auditPendingNotice,
    ) {}

    public function forUnit(ReservationUnit $unit, User $user, bool $leftYesterday = false): UnitCheckOutPreviewData
    {
        $property = $unit->property()->with('settings')->firstOrFail();
        $businessDate = $this->currentBusinessDate->date($property);

        $pendingLines = $businessDate !== null && ! $leftYesterday
            ? $this->pendingNightQuote->lines($unit, $businessDate)
            : [];

        $base = $this->settlement->for(
            $unit,
            canRefund: $user->can(PermissionEnum::PaymentRefund->value),
            canCollect: $user->can(PermissionEnum::PaymentRecord->value),
            canMoveCharges: $user->can(PermissionEnum::FolioTransfer->value),
            pendingLines: $pendingLines,
        );

        $isEarly = $businessDate !== null && $this->earlyCheckOutRule->isOffered($unit, $businessDate->toDateString(), $leftYesterday);
        $isOverdue = $businessDate !== null && $this->pendingNightQuote->isOverdue($unit, $businessDate);
        $earlyFee = null;

        if ($isEarly) {
            /** @var CarbonImmutable $businessDate */
            $policy = RoomRevenuePolicy::query()
                ->where('property_id', $property->id)
                ->where('code', SystemTransactionCode::EarlyDepartureRevenue->value)
                ->first();

            if ($policy !== null) {
                $newDeparture = $this->earlyCheckOutRule->newDeparture($property, $businessDate, $leftYesterday);
                $earlyFee = (string) $this->policyFeeQuote->calculate($policy, $unit, $businessDate, $newDeparture)->amount->getAmount();
            }
        }

        return new UnitCheckOutPreviewData(
            balance: $base->balance,
            owing: $base->owing,
            depositHeld: $base->depositHeld,
            refundDefault: $base->refundDefault,
            depositMethod: $base->depositMethod,
            canRefund: $base->canRefund,
            folioKey: $base->folioKey,
            error: $base->error,
            canCollect: $base->canCollect,
            rooms: $base->rooms,
            otherLineIds: $base->otherLineIds,
            receivesScheduled: $base->receivesScheduled,
            canMoveCharges: $base->canMoveCharges,
            refundable: $base->refundable,
            refundParts: $base->refundParts,
            charges: $base->charges,
            paid: $base->paid,
            pendingLines: $base->pendingLines,
            pendingTotal: $base->pendingTotal,
            masterBalance: $base->masterBalance,
            thirdPartyBalance: $base->thirdPartyBalance,
            fingerprint: $base->fingerprint,
            auditPending: $this->auditPendingNotice->block($property),
            isEarly: $isEarly,
            earlyFee: $earlyFee,
            isOverdue: $isOverdue,
        );
    }
}
