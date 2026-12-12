<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Folio\FolioStatus;
use App\Enums\Reservations\BookingSummaryTitle;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSummarySetting;
use App\Models\Reservations\Reservation;
use App\Services\BusinessDates\PropertyToday;
use Brick\Math\BigDecimal;

/**
 * Builds the server-side data model for a reservation's Booking Summary (proforma) PDF.
 */
final class BookingSummaryBuilder
{
    public function __construct(
        private ReservationOverview $overview,
        private PropertyToday $propertyToday,
        private ReservationDocumentDetails $details,
        private FolioPaymentRows $paymentRows,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Property $property, Reservation $reservation, bool $withoutPrices = false): array
    {
        $reservation->loadMissing(['booker', 'company', 'bookingSource']);
        $setting = BookingSummarySetting::query()->where('property_id', $property->id)->first();
        $title = ($setting !== null ? $setting->title : BookingSummaryTitle::ProformaInvoice)->label();
        $built = $this->overview->build($reservation, canViewGuests: true);
        $now = $this->propertyToday->now($property);

        $paymentRows = [];

        if (! $withoutPrices) {
            $folios = Folio::query()
                ->where('property_id', $property->id)
                ->where('reservation_id', $reservation->id)
                ->where('status', '!=', FolioStatus::Voided->value)
                ->with('payerCompany:id,name')
                ->get()
                ->keyBy('id');
            $paymentRows = $this->paymentRows->for($property->id, $folios, $reservation->company?->name)['rows'];
        }

        $projectedBalanceIsCredit = BigDecimal::of($built['money']['projected_balance'])->isNegative();

        return [
            'title' => $title,
            'propertyName' => $property->name,
            'reference' => $reservation->reference,
            'shortCode' => $reservation->short_code,
            'asAt' => $now->format('d M Y, H:i'),
            'billTo' => $reservation->company !== null ? $reservation->company->name : $reservation->booker->full_name,
            'externalReference' => $reservation->external_reference,
            'currency' => (string) ($property->settings->currency ?? 'MYR'),
            'withoutPrices' => $withoutPrices,
            'cancellationPolicies' => ($setting->show_cancellation_policy ?? true) ? $this->details->cancellationPolicies($property, 'en') : [],
            'paymentDetails' => ! $withoutPrices && ($setting->show_payment_details ?? true) ? $this->details->paymentDetails($property) : [],
            'staySummary' => $built['staySummary'],
            'money' => $built['money'],
            'projectedBalanceIsCredit' => $projectedBalanceIsCredit,
            'payments' => $paymentRows,
            'units' => $built['units'],
        ];
    }
}
