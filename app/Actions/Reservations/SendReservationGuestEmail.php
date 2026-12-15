<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Reservations\GuestEmailKey;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Notifications\Reservations\ReservationGuestNotification;
use App\Services\Folio\FolioReadSnapshot;
use App\Services\Reservations\BookingSummaryBuilder;
use App\Services\Reservations\ConfirmationLetterBuilder;
use App\Services\Reservations\GuestEmailTemplates;
use App\Services\Reservations\ReservationOverview;
use App\Support\SafePdfFactory;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Dispatches a property-scoped guest email after commit with PDF attachment and mail-log context.
 */
final class SendReservationGuestEmail
{
    public function __construct(
        private GuestEmailTemplates $templates,
        private ReservationOverview $overview,
        private ConfirmationLetterBuilder $letterBuilder,
        private BookingSummaryBuilder $summaryBuilder,
        private SafePdfFactory $pdfFactory,
        private FolioReadSnapshot $snapshot,
    ) {}

    public function __invoke(
        User $actor,
        Property $property,
        Reservation $reservation,
        GuestEmailKey $key,
        string $recipientEmail,
        string $locale = 'en',
    ): void {
        $notification = $this->snapshot->run($property, fn (): ReservationGuestNotification => $this->notification($property, $reservation, $key, $locale));

        DB::transaction(function () use ($actor, $property, $reservation, $key, $recipientEmail, $notification): void {
            activity()
                ->performedOn($reservation)
                ->causedBy($actor)
                ->event('reservation.email_sent')
                ->withProperties([
                    'property_id' => $property->id,
                    'email_key' => $key->value,
                ])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Guest email queued for reservation');

            DB::afterCommit(static function () use ($property, $recipientEmail, $notification): void {
                Context::scope(
                    static fn () => Notification::route('mail', $recipientEmail)->notify($notification),
                    ['property_id' => $property->id],
                );
            });
        });
    }

    private function notification(Property $property, Reservation $reservation, GuestEmailKey $key, string $locale): ReservationGuestNotification
    {
        $property->loadMissing('settings');
        $reservation->loadMissing(['booker', 'property.settings']);
        $built = $this->overview->build($reservation, canViewGuests: true);
        $arrival = (string) ($built['staySummary']['first_arrival'] ?? '');
        $departure = (string) ($built['staySummary']['last_departure'] ?? '');
        $currency = (string) ($property->settings->currency ?? 'MYR');

        $withoutPrices = $reservation->company_id !== null;
        $rendered = $this->templates->render($property, $key, [
            'guest_name' => $reservation->booker->full_name,
            'hotel_name' => $property->name,
            'reference' => $reservation->reference,
            'stay_dates' => trim($arrival.' – '.$departure, ' –'),
            'balance' => $withoutPrices ? '—' : $currency.' '.$built['money']['balance'],
        ]);

        $pdfBytes = $key === GuestEmailKey::BookingConfirmation
            ? $this->pdfFactory->fromView('pdf.confirmation-letter', $this->letterBuilder->build($property, $reservation, $locale))->output()
            : $this->pdfFactory->fromView('pdf.booking-summary', $this->summaryBuilder->build($property, $reservation, withoutPrices: $withoutPrices))->output();

        $filename = sprintf('%s-%s.pdf', $key->value, strtolower($reservation->reference));

        return new ReservationGuestNotification(
            emailSubject: $rendered['subject'],
            emailBody: $rendered['body'],
            replyToEmail: $property->contact_email,
            attachmentName: $filename,
            attachmentPdfBase64: base64_encode($pdfBytes),
        );
    }
}
