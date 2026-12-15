<?php

declare(strict_types=1);

namespace App\Services\Facilities;

use App\Exceptions\ActionRefused;
use App\Models\Facilities\Facility;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Services\Catalogues\TaxCalculator;
use Brick\Money\Money;

final class FacilityBookingQuote
{
    public function __construct(private readonly FacilityBookingTerms $terms, private readonly TaxCalculator $taxes) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function forReservation(Property $property, array $input): array
    {
        $facility = Facility::query()->where('property_id', $property->id)->with(['sessions', 'chargeItem.transactionCode'])->findOrFail((int) $input['facility_id']);
        $facility->setRelation('property', $property);
        $reservation = Reservation::query()->where('property_id', $property->id)->with('booker')->findOrFail((int) $input['reservation_id']);
        $folio = isset($input['folio_id']) ? Folio::query()->where('property_id', $property->id)->where('reservation_id', $reservation->id)
            ->with('payerGuest')->findOrFail($input['folio_id']) : null;
        try {
            $terms = $this->terms->prepare($facility, $input);
        } catch (ActionRefused $refusal) {
            return ['amount' => null, 'total' => null, 'refusal' => $refusal->errorCode, 'message' => $refusal->getMessage()];
        }
        if ($terms['unit_amount'] === null) {
            return ['amount' => null, 'total' => null, 'refusal' => null, 'message' => null];
        }
        $quantity = $facility->rate_basis->quantity($terms['starts_at'], $terms['ends_at'], $terms['quantity'], $facility->booked_by, $terms['private']);
        $amount = Money::of((string) $terms['unit_amount'], $property->settings->currency)->multipliedBy($quantity);
        $tax = $this->taxes->calculate($property, $facility->chargeItem->transactionCode, $amount, (string) $quantity,
            $folio->payerGuest->nationality_code ?? $reservation->booker?->nationality_code);

        return ['amount' => (string) $amount->getAmount(), 'total' => $tax->grossAmount === null ? null : (string) $tax->grossAmount->getAmount(),
            'refusal' => $tax->refusalReason, 'message' => null];
    }
}
