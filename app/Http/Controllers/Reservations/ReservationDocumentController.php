<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\SaveConfirmationLetter;
use App\Actions\Reservations\SendReservationGuestEmail;
use App\Enums\Reservations\GuestEmailKey;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Reservations\BookingSummaryBuilder;
use App\Services\Reservations\ConfirmationLetterBuilder;
use App\Support\SafePdfFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Generates confirmation letter and booking summary PDFs via SafePdfFactory and sends guest emails.
 */
final class ReservationDocumentController extends Controller
{
    public function confirmationLetter(
        Request $request,
        Property $property,
        Reservation $reservation,
        ConfirmationLetterBuilder $builder,
        SafePdfFactory $pdfFactory,
    ): Response {
        $locale = is_string($request->query('locale')) && in_array($request->query('locale'), ['en', 'ms'], true)
            ? $request->query('locale')
            : 'en';

        $pdf = $pdfFactory->fromView('pdf.confirmation-letter', $builder->build($property, $reservation, $locale));

        return $pdf->stream(sprintf('confirmation-letter-%s.pdf', strtolower($reservation->reference)));
    }

    public function updateConfirmationLetter(
        Request $request,
        Property $property,
        Reservation $reservation,
        SaveConfirmationLetter $saveLetter,
    ): RedirectResponse {
        $validated = $request->validate([
            'locale' => ['nullable', 'string', Rule::in(['en', 'ms'])],
            'body' => ['required', 'string', 'max:10000'],
            'show_recipient' => ['nullable', 'boolean'],
            'show_prices' => ['nullable', 'boolean'],
            'show_cancellation_policy' => ['nullable', 'boolean'],
            'show_payment_details' => ['nullable', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $saveLetter->save($user, $property, $reservation, $validated);

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }

    public function resetConfirmationLetter(
        Request $request,
        Property $property,
        Reservation $reservation,
        SaveConfirmationLetter $saveLetter,
    ): RedirectResponse {
        $locale = is_string($request->input('locale')) && in_array($request->input('locale'), ['en', 'ms'], true)
            ? $request->input('locale')
            : 'en';

        /** @var User $user */
        $user = $request->user();
        $saveLetter->reset($user, $property, $reservation, $locale);

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }

    public function bookingSummary(
        Request $request,
        Property $property,
        Reservation $reservation,
        BookingSummaryBuilder $builder,
        SafePdfFactory $pdfFactory,
    ): Response {
        $withoutPrices = $request->boolean('without_prices');
        $pdf = $pdfFactory->fromView('pdf.booking-summary', $builder->build($property, $reservation, $withoutPrices));

        return $pdf->stream(sprintf('booking-summary-%s.pdf', strtolower($reservation->reference)));
    }

    public function sendEmail(
        Request $request,
        Property $property,
        Reservation $reservation,
        SendReservationGuestEmail $sendEmail,
    ): RedirectResponse {
        $validated = $request->validate([
            'email_key' => ['required', 'string', Rule::enum(GuestEmailKey::class)],
            'recipient_email' => ['required', 'string', 'email:rfc', 'max:255'],
            'locale' => ['nullable', 'string', Rule::in(['en', 'ms'])],
        ]);

        /** @var User $user */
        $user = $request->user();
        $sendEmail(
            $user,
            $property,
            $reservation,
            GuestEmailKey::from((string) $validated['email_key']),
            (string) $validated['recipient_email'],
            (string) ($validated['locale'] ?? 'en'),
        );

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }
}
