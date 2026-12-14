<?php

declare(strict_types=1);

namespace App\Actions\SelfCheckIn;

use App\Actions\FrontDesk\CheckOutUnit;
use App\Actions\Reservations\CloseFolio;
use App\Enums\Reservations\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\SelfCheckIn\BookingPreCheckInToken;
use App\Services\Folio\OpenBusinessDate;
use App\Services\FrontDesk\CheckOutRefundPool;
use App\Services\FrontDesk\CheckOutSettlement;
use App\Services\Payments\OnlineRefundLedger;
use App\Services\SelfCheckIn\StayAccess;
use Illuminate\Support\Facades\DB;

final class CheckOutGuestStay
{
    public function __construct(private StayAccess $access, private OpenBusinessDate $date, private CheckOutSettlement $settlement,
        private CheckOutRefundPool $deposits, private OnlineRefundLedger $pending, private CheckOutUnit $checkOut, private CloseFolio $close) {}

    public function __invoke(Property $property, int $grantId): void
    {
        DB::transaction(function () use ($property, $grantId): void {
            $stay = $this->access->resolve($property, $grantId, forUpdate: true);
            if ($stay === null || $stay->status !== UnitStatus::CheckedIn) {
                throw ActionRefused::because(__('Stay access unavailable.'), 'stay_access_unavailable', 404);
            }
            if ($this->date->lockForProperty($property->id) === null) {
                throw ActionRefused::because(__('The business date is closed. Ask the front desk to check out.'), 'business_date_closed', 409);
            }
            $folios = $this->settlement->folios($stay, lockOpen: true);
            foreach ($folios as $folio) {
                if ($this->pending->pendingOnFolio($folio)->isPositive()) {
                    throw ActionRefused::because(__('A refund is pending. Ask the front desk to check out.'), 'refund_pending', 409);
                }
            }
            if ($this->deposits->heldDeposits($folios)->isNotEmpty()) {
                throw ActionRefused::because(__('A deposit is still held. Ask the front desk to check out.'), 'deposit_held', 409);
            }
            $result = ($this->checkOut)(null, $stay);
            if ($result->refusal !== null) {
                throw ActionRefused::because(__('The stay cannot be checked out online. Ask the front desk for help.'), $result->refusal, 409);
            }
            foreach ($folios as $folio) {
                $closed = ($this->close)(null, $property, $stay->reservation, $folio);
                if ($closed->isRefused()) {
                    throw ActionRefused::because(__('Ask the front desk to close this stay.'), 'assistance_required', 409);
                }
            }
            BookingPreCheckInToken::query()->forStay($stay)->unrevoked()->update(['revoked_at' => now()]);
        });
    }
}
