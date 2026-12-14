<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Actions\FrontDesk\CancelUnits;
use App\Data\BookingEngine\CancelBookingOnlineResult;
use App\Exceptions\ActionRefused;
use App\Models\BookingEngine\BookingHold;
use App\Models\Reservations\Reservation;
use App\Services\BookingEngine\OnlineCancellationQuotes;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Cancel a guest's whole online booking and ask Curlec for the refund, in one transaction, so neither happens alone.
 * `$expectedRefund` is the amount the guest saw: when it differs, for example because the free window has closed, it is
 * refused and nothing is written. The actor is null, because a guest is not a user. The guest and staff are told after
 * the commit.
 */
final class CancelBookingOnline
{
    public function __construct(
        private OnlineCancellationQuotes $quotes,
        private CancelUnits $cancelUnits,
        private RefundCancelledUnits $refundCancelledUnits,
        private NotifyOnlineCancellation $notifyOnlineCancellation,
        private AnnounceBookingHoldRooms $announce,
    ) {}

    public function __invoke(BookingHold $hold, string $expectedRefund): CancelBookingOnlineResult
    {
        try {
            return DB::transaction(fn (): CancelBookingOnlineResult => $this->cancel($hold, $expectedRefund), 3);
        } catch (ActionRefused $refused) {
            return $refused->errorCode === CancelBookingOnlineResult::REFUSAL_REFUND_CHANGED
                ? CancelBookingOnlineResult::refundChanged($refused->getMessage())
                : CancelBookingOnlineResult::refused();
        }
    }

    private function cancel(BookingHold $hold, string $expectedRefund): CancelBookingOnlineResult
    {
        $reservation = Reservation::query()
            ->where('property_id', $hold->property_id)
            ->findOrFail($hold->reservation_id);
        $reservation->units()->orderBy('id')->lockForUpdate()->get(['id']);
        $quote = $this->quotes->for($reservation);

        if (! $quote->canCancel()) {
            return CancelBookingOnlineResult::closed($quote->message());
        }

        if (preg_match('/^\d+(\.\d{1,2})?$/', $expectedRefund) !== 1 || ! BigDecimal::of($expectedRefund)->isEqualTo($quote->refund)) {
            return CancelBookingOnlineResult::refundChanged($quote->refund);
        }

        $unitIds = array_keys($quote->fees);
        $reason = __('Cancelled by the guest online');
        $cancelled = ($this->cancelUnits)(null, $reservation, $unitIds, reason: $reason, expectedFees: $quote->fees);

        if ($cancelled->isRefused()) {
            throw ActionRefused::because(__('The booking could not be cancelled. Contact the property.'));
        }

        $refund = ($this->refundCancelledUnits)(null, $reservation, $unitIds, $reason);

        if ($refund->isRefused() || $refund->amount === null) {
            throw ActionRefused::because(__('The refund could not be arranged. Contact the property.'));
        }

        if (! BigDecimal::of($refund->amount)->isEqualTo($quote->refund)) {
            throw ActionRefused::because($refund->amount, CancelBookingOnlineResult::REFUSAL_REFUND_CHANGED);
        }

        ($this->announce)($hold);
        DB::afterCommit(fn () => ($this->notifyOnlineCancellation)($reservation, $refund->amount));

        return CancelBookingOnlineResult::done($refund->amount);
    }
}
