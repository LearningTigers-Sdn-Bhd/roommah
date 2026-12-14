<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\Models\BookingEngine\BookingHold;
use App\Models\Payments\GatewayRefund;
use App\Models\Reservations\ReservationCancellationTerm;
use App\Models\Reservations\ReservationUnit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A guest's own booking: its reference, dates, rooms, what was paid and what cancelling now gives back.
 */
final class ManagedBookingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BookingHold $hold */
        $hold = $this->resource;
        $reservation = $hold->reservation;
        $property = $hold->property;
        $savedTerms = ReservationCancellationTerm::query()
            ->with('steps')
            ->where('property_id', $property->id)
            ->where('reservation_id', $reservation->id)
            ->first();

        return [
            'reference' => $reservation->reference,
            'short_code' => $reservation->short_code,
            'status' => $reservation->status->value,
            'arrival' => $hold->arrival_date->toDateString(),
            'departure' => $hold->departure_date->toDateString(),
            'currency' => $property->settings->currency,
            'paid' => (string) $hold->total_amount,
            'guest_name' => (string) ($reservation->booker->full_name ?? $hold->guest_name),
            'refunds' => GatewayRefund::query()->where('property_id', $property->id)
                ->whereRelation('gatewayPayment', 'booking_hold_id', $hold->id)->orderBy('id')->get()
                ->map(fn (GatewayRefund $refund): array => ['amount' => $refund->amount, 'status' => $refund->status->value])->all(),
            'rooms' => $reservation->units->map(static fn (ReservationUnit $unit): array => [
                'room_type' => $unit->roomType?->name,
                'adults' => $unit->adults,
                'children' => $unit->children,
            ])->all(),
            'cancellation_terms' => $savedTerms === null ? null : [
                'charge_mode' => $savedTerms->charge_mode->value,
                'amount' => $savedTerms->amount,
                'percent' => $savedTerms->percent,
                'percent_basis' => $savedTerms->percent_basis?->value,
                'applies_to' => $savedTerms->applies_to->value,
                'text_en' => $savedTerms->text_en,
                'text_ms' => $savedTerms->text_ms,
                'steps' => $savedTerms->steps->map(static fn ($step): array => [
                    'days_before' => $step->days_before,
                    'amount' => $step->amount,
                    'percent' => $step->percent,
                ])->all(),
            ],
        ];
    }
}
