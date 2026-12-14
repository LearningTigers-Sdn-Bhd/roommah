<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Enums\Commissions\CommissionService;
use App\Enums\Payments\GatewayPaymentStatus;
use App\Enums\Payments\PaymentMode;
use App\Models\BookingEngine\BookingHold;
use App\Models\Payments\GatewayPayment;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Services\Commissions\ChannelManagerCommission;
use App\Services\Commissions\ReservationRoomRevenue;
use App\Services\Folio\OpenBusinessDate;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

final class RecordDueCommissions
{
    public function __construct(
        private OpenBusinessDate $businessDate,
        private RecordBookingEngineMoney $money,
        private RecordReservationCommission $commission,
        private ReservationRoomRevenue $revenue,
        private ChannelManagerCommission $channel,
    ) {}

    public function __invoke(Property $property, int $reservationId): void
    {
        DB::transaction(function () use ($property, $reservationId): void {
            if ($this->businessDate->lockForProperty($property->id) === null) {
                return;
            }

            // Period cancellation and commission recording must not race.
            Property::query()->lockForUpdate()->findOrFail($property->id);

            $reservation = Reservation::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($reservationId);
            $reservation->setRelation('property', $property);
            $units = $reservation->units()->where('property_id', $property->id)->get();
            if ($units->isEmpty() || $units->contains(fn (ReservationUnit $unit): bool => ! $unit->status->hasEnded())) {
                return;
            }

            $departure = $units->max(fn (ReservationUnit $unit): string => $unit->departure_date->toDateString());
            $this->record($reservation, $departure);
        });
    }

    private function record(Reservation $reservation, string $departure): void
    {
        $base = $this->revenue->for($reservation);
        if ($this->channel->appliesTo($reservation)) {
            ($this->commission)($reservation, CommissionService::ChannelManager, $base, $departure);
        }

        $hold = BookingHold::query()->where('property_id', $reservation->property_id)->where('reservation_id', $reservation->id)->first();
        if ($hold === null || $reservation->property->settings->currency !== 'MYR' || ! GatewayPayment::query()
            ->where('property_id', $reservation->property_id)->where('booking_hold_id', $hold->id)
            ->where('mode', PaymentMode::Live)->where('status', GatewayPaymentStatus::Paid)->exists()) {
            return;
        }

        ($this->money)($reservation);
        $totals = $hold->lines()->pluck('room_total');
        if (! $totals->isEmpty() && ! $totals->containsStrict(null)) {
            $cap = $totals->reduce(fn (BigDecimal $sum, string $total): BigDecimal => $sum->plus($total), BigDecimal::zero());
            $base = BigDecimal::min($base, $cap);
        }
        ($this->commission)($reservation, CommissionService::BookingEngine, $base, $departure);
    }
}
