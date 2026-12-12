<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Reservations\ConfirmationLetterTitle;
use App\Models\Property\Property;
use App\Models\Reservations\ConfirmationLetterSetting;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationConfirmationLetter;
use App\Services\BusinessDates\PropertyToday;
use App\Support\SafePdfFactory;

/**
 * Resolves and safely renders a reservation's confirmation letter for PDF output (SEC-16).
 */
final class ConfirmationLetterBuilder
{
    public const string DEFAULT_BODY = "Dear {{guest_name}},\n\nThank you for choosing {{property_name}}. We are pleased to confirm your stay ({{reference}}) from {{arrival_date}} to {{departure_date}}.\n\nWe look forward to welcoming you.";

    public function __construct(
        private ReservationOverview $overview,
        private PropertyToday $propertyToday,
        private SafePdfFactory $pdfFactory,
        private ReservationDocumentDetails $details,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Property $property, Reservation $reservation, string $locale = 'en'): array
    {
        $reservation->loadMissing(['booker', 'company']);
        $setting = ConfirmationLetterSetting::query()->where('property_id', $property->id)->first();
        $custom = ReservationConfirmationLetter::query()
            ->where('property_id', $property->id)
            ->where('reservation_id', $reservation->id)
            ->where('locale', $locale)
            ->first();

        $built = $this->overview->build($reservation, canViewGuests: true);
        $rawBody = $custom !== null
            ? $custom->body
            : ($setting !== null && $setting->default_body !== null ? $setting->default_body : self::DEFAULT_BODY);

        $values = [
            '{{guest_name}}' => e($reservation->booker->full_name),
            '{{property_name}}' => e($property->name),
            '{{reference}}' => e($reservation->reference),
            '{{arrival_date}}' => e((string) ($built['staySummary']['first_arrival'] ?? '')),
            '{{departure_date}}' => e((string) ($built['staySummary']['last_departure'] ?? '')),
            '{{nights}}' => (string) $built['staySummary']['room_nights'],
        ];

        $interpolated = strtr($rawBody, $values);
        $bodyHtml = $this->pdfFactory->renderMarkdown($interpolated);
        $hidePrices = $reservation->company_id !== null || ($custom !== null && ! $custom->show_prices);

        return [
            'title' => ($setting !== null ? $setting->title : ConfirmationLetterTitle::ConfirmationLetter)->label(),
            'propertyName' => $property->name,
            'reference' => $reservation->reference,
            'issuedDate' => $this->propertyToday->date($property)->format('d M Y'),
            'recipientName' => $reservation->booker->full_name,
            'showRecipient' => $custom === null || $custom->show_recipient,
            'showPrices' => ! $hidePrices,
            'cancellationPolicies' => ($custom->show_cancellation_policy ?? true) ? $this->details->cancellationPolicies($property, $locale) : [],
            'paymentDetails' => ! $hidePrices && ($custom->show_payment_details ?? false) ? $this->details->paymentDetails($property) : [],
            'bodyHtml' => $bodyHtml,
            'currency' => (string) ($property->settings->currency ?? 'MYR'),
            'staySummary' => $built['staySummary'],
            'money' => $built['money'],
            'units' => $built['units'],
        ];
    }
}
