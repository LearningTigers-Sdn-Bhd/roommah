<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Actions\Payments\RecordPayment;
use App\Actions\Reservations\CreateBooking;
use App\Data\BookingEngine\ConfirmBookingHoldResult;
use App\Data\Payments\NewPaymentData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Enums\BookingEngine\BookingHoldStatus;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\BookingSourceType;
use App\Exceptions\ActionRefused;
use App\Models\BookingEngine\BookingHold;
use App\Models\BookingEngine\BookingHoldLine;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Payments\GatewayPayment;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\Rooms\RoomType;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Turn a Paid hold into a booking, in one transaction, once per order. The hold is marked Confirmed first, because a Paid
 * hold counts in availability and `AddUnit` would otherwise refuse its own rooms. Then a new guest and the booking, on
 * the Booking Engine source with no staff actor, so every rule still applies. A line whose rates changed since the hold
 * keeps the price the guest paid, as a price override. Each unit takes its line's share of the payment as an Advance with
 * the key `online:{order}:{unit}`. A refusal rolls it all back, and the hold stays Paid. After the commit,
 * `NotifyOnlineBooking` emails the guest and notifies staff, once.
 */
final class ConfirmBookingHold
{
    /** A staff booking locks its room types in line order, so this can deadlock with it. */
    private const int ATTEMPTS = 3;

    public function __construct(
        private CreateBooking $createBooking,
        private RecordPayment $recordPayment,
        private RateQuoteService $rateQuoteService,
        private NotifyOnlineBooking $notifyOnlineBooking,
        private SaveCancellationTerms $saveCancellationTerms,
        private AnnounceBookingHoldRooms $announce,
    ) {}

    public function __invoke(BookingHold $hold, GatewayPayment $payment): ConfirmBookingHoldResult
    {
        try {
            return DB::transaction(fn (): ConfirmBookingHoldResult => $this->confirm($hold, $payment), self::ATTEMPTS);
        } catch (ActionRefused $refused) {
            return ConfirmBookingHoldResult::refused($refused->errorCode);
        }
    }

    private function confirm(BookingHold $hold, GatewayPayment $payment): ConfirmBookingHoldResult
    {
        RoomType::query()
            ->where('property_id', $hold->property_id)
            ->whereIn('id', $hold->lines()->reorder()->select('room_type_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);

        $locked = BookingHold::query()
            ->with(['property', 'lines.children', 'lines.roomType', 'lines.ratePlan'])
            ->where('property_id', $hold->property_id)
            ->lockForUpdate()
            ->findOrFail($hold->id);

        if ($locked->status === BookingHoldStatus::Confirmed && $locked->reservation_id !== null) {
            return ConfirmBookingHoldResult::confirmed(Reservation::query()->where('property_id', $locked->property_id)->findOrFail($locked->reservation_id));
        }

        if ($locked->status !== BookingHoldStatus::Paid) {
            return ConfirmBookingHoldResult::refused(ConfirmBookingHoldResult::REFUSAL_NOT_PAID);
        }

        $source = BookingSource::query()
            ->where('property_id', $locked->property_id)
            ->where('type', $locked->booking_client_id === null ? BookingSourceType::WalkIn->value : BookingSourceType::BookingEngine->value)
            ->where('is_system', true)
            ->first();
        $method = PaymentMethod::query()
            ->where('property_id', $locked->property_id)
            ->where('type', PaymentMethodType::Online->value)
            ->first();

        if ($source === null) {
            return ConfirmBookingHoldResult::refused(ConfirmBookingHoldResult::REFUSAL_NO_SOURCE);
        }

        if ($method === null) {
            return ConfirmBookingHoldResult::refused(ConfirmBookingHoldResult::REFUSAL_NO_METHOD);
        }

        $locked->update(['status' => BookingHoldStatus::Confirmed]);

        $booking = ($this->createBooking)(null, $locked->property, $this->bookingData($locked, $source));

        if ($booking->isRefused()) {
            throw ActionRefused::because((string) $booking->refusal, (string) $booking->refusal);
        }

        $reservation = $booking->reservation;

        if ($reservation === null) {
            throw ActionRefused::because('unit_not_found', 'unit_not_found');
        }

        ($this->saveCancellationTerms)($reservation);
        $this->postPayments($locked, $payment, $reservation, $method);
        $locked->update(['reservation_id' => $reservation->id]);
        ($this->announce)($locked);

        DB::afterCommit(fn () => ($this->notifyOnlineBooking)($locked, $reservation));

        return ConfirmBookingHoldResult::confirmed($reservation);
    }

    private function bookingData(BookingHold $hold, BookingSource $source): NewBookingData
    {
        return new NewBookingData(
            bookingSource: $source,
            units: array_values($hold->lines->map(function (BookingHoldLine $line) use ($hold): NewUnitData {
                $childAges = array_values($line->children->pluck('age')->all());
                $overrideTotal = $this->paidPrice($hold, $line, $childAges);

                return new NewUnitData(
                    roomTypeId: $line->room_type_id,
                    ratePlanId: $line->rate_plan_id,
                    arrivalDate: $hold->arrival_date,
                    departureDate: $hold->departure_date,
                    adults: $line->adults,
                    childAges: $childAges,
                    overrideTotal: $overrideTotal,
                    overrideReason: $overrideTotal === null ? null : (string) __('Booked online'),
                );
            })->all()),
            guests: [new NewBookingGuestData(
                profile: [
                    'full_name' => (string) $hold->guest_name,
                    'email' => $hold->guest_email,
                    'phone' => $hold->guest_phone,
                    'nationality_code' => $hold->guest_nationality,
                ],
                unitIndex: 0,
            )],
            billingMode: BillingMode::EachPays,
            notes: $hold->special_requests,
        );
    }

    /**
     * The price the guest paid, when today's rates give another one. With no change this is null, so the nights keep their
     * own prices. A stay that can no longer be priced is left to `AddUnit`, which refuses it.
     *
     * @param  list<int>  $childAges
     */
    private function paidPrice(BookingHold $hold, BookingHoldLine $line, array $childAges): ?string
    {
        if ($line->room_total === null || $line->ratePlan === null || $line->roomType === null) {
            return null;
        }

        $quote = $this->rateQuoteService->quote(new RateQuoteRequest(
            $line->ratePlan,
            $line->roomType,
            $hold->arrival_date,
            $hold->departure_date,
            $line->adults,
            $childAges,
            1,
        ));

        return $quote->isRefused() || $quote->total === null || BigDecimal::of($line->room_total)->isEqualTo($quote->total->getAmount())
            ? null
            : $line->room_total;
    }

    /**
     * One `payments` row for each unit, each for its line's share. Units and lines are in the same order.
     */
    private function postPayments(BookingHold $hold, GatewayPayment $payment, Reservation $reservation, PaymentMethod $method): void
    {
        $units = $reservation->units()->orderBy('id')->get()->values();

        foreach ($hold->lines->values() as $index => $line) {
            $unit = $units->get($index);

            if ($unit === null) {
                throw ActionRefused::because('unit_not_found', 'unit_not_found');
            }

            $key = "online:{$payment->order_id}:{$unit->id}";
            $result = ($this->recordPayment)(null, $reservation, null, $unit, new NewPaymentData(
                paymentMethodId: $method->id,
                purpose: PaymentPurpose::Advance,
                amount: (string) $line->amount,
                reference: $payment->gateway_payment_id,
                idempotencyKey: $key,
                allowOnline: true,
            ));

            if ($result->isRefused()) {
                throw ActionRefused::because((string) $result->refusal, (string) $result->refusal);
            }
        }
    }
}
