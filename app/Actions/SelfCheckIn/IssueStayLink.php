<?php

declare(strict_types=1);

namespace App\Actions\SelfCheckIn;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\SelfCheckIn\BookingPreCheckInToken;
use App\Notifications\SelfCheckIn\StayLinkNotification;
use App\Services\SelfCheckIn\StayAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

final class IssueStayLink
{
    public function __construct(private readonly StayAccess $access) {}

    public function __invoke(Property $property, int $reservationId, int $unitId, bool $sendEmail): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return DB::transaction(function () use ($property, $reservationId, $unitId, $sendEmail, $token): string {
            $stay = ReservationUnit::query()->where('property_id', $property->id)->where('reservation_id', $reservationId)
                ->lockForUpdate()->findOrFail($unitId);
            if (! $this->access->enabled($property)) {
                throw ActionRefused::because(__('Self check-in is not available at this property.'), 'self_check_in_unavailable', status: 404);
            }

            if (! in_array($stay->status, StayAccess::OPEN_STATUSES, true)) {
                throw ActionRefused::because(__('This stay is no longer eligible for a self check-in link.'), 'stay_link_unavailable');
            }

            $delivery = $sendEmail ? $this->delivery($property, $reservationId) : null;
            $expiresAt = $this->access->expiresAt($property, $stay);
            $now = now();
            if ($expiresAt->lte($now)) {
                throw ActionRefused::because(__('This stay is no longer eligible for a self check-in link.'), 'stay_link_unavailable');
            }

            BookingPreCheckInToken::query()->forStay($stay)->unrevoked()->update(['revoked_at' => $now]);
            $grant = BookingPreCheckInToken::query()->create([
                'property_id' => $property->id,
                'reservation_unit_id' => $stay->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => $expiresAt,
            ]);

            activity()->performedOn($stay)->event('self-check-in.link-issued')
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })->log('Self check-in link issued');

            if ($delivery !== null) {
                Notification::route('mail', $delivery['email'])->notify(new StayLinkNotification(
                    $property->id, $grant->id, $delivery['mailer'], $token,
                ));
            }

            return $token;
        }, attempts: 3);
    }

    /** @return array{email: string, mailer: string} */
    private function delivery(Property $property, int $reservationId): array
    {
        $mailer = StayLinkNotification::deliveryMailer();
        if ($mailer === null) {
            throw ActionRefused::because(__('Configure a mail delivery service before sending a stay link.'), 'stay_link_email_unavailable');
        }

        $reservation = Reservation::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($reservationId);
        $email = $this->access->bookerEmail($reservation, forUpdate: true);
        if ($email === null) {
            throw ActionRefused::because(__('Add a valid email to the booking contact before sending a stay link.'), 'stay_link_email_unavailable');
        }

        return ['email' => $email, 'mailer' => $mailer];
    }
}
