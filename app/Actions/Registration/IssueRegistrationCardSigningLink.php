<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Data\Registration\IssuedSigningLinkData;
use App\Enums\Registration\RegistrationCardStatus;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Registration\RegistrationCard;
use App\Models\User;
use App\Notifications\Registration\RegistrationCardLinkNotification;
use App\Services\Registration\PropertyRegistrationCardRequirement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

final class IssueRegistrationCardSigningLink
{
    public const int TTL_DAYS = 7;

    public function __construct(
        private PropertyRegistrationCardRequirement $requirement,
    ) {}

    /**
     * Issue a new high-entropy signing link for a draft card, invalidating any prior link.
     * Stores only the SHA-256 hash of the token and never logs the plaintext token.
     */
    public function __invoke(User $actor, RegistrationCard $card, bool $sendEmail = false): IssuedSigningLinkData
    {
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $expiresAt = now()->addDays(self::TTL_DAYS);

        $context = DB::transaction(function () use ($actor, $card, $tokenHash, $expiresAt): array {
            $locked = RegistrationCard::query()
                ->where('property_id', $card->property_id)
                ->lockForUpdate()
                ->with(['property.settings', 'unitGuest.guest'])
                ->findOrFail($card->id);

            if ($locked->status !== RegistrationCardStatus::Draft) {
                throw ActionRefused::because(
                    __('Only a draft registration card can receive a signing link.'),
                    'card_not_draft',
                );
            }

            if (! $this->requirement->canHaveCard($locked->unitGuest)) {
                throw ActionRefused::because(
                    __('This stay or guest is not eligible for a registration card.'),
                    'card_ineligible',
                );
            }

            $locked->forceFill([
                'signing_token_hash' => $tokenHash,
                'signing_token_expires_at' => $expiresAt,
                'signing_token_sent_at' => now(),
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('registration_card.link_issued')
                ->withProperties([
                    'expires_at' => $expiresAt->toIso8601String(),
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Registration card signing link issued');

            return [
                'propertyName' => $locked->property->name,
                'timeZone' => $locked->property->settings->time_zone ?? 'UTC',
                'guestEmail' => $locked->unitGuest->guest->email,
            ];
        });

        $url = route('guest.registration-cards.show', ['token' => $plainToken]);
        $sent = false;

        if ($sendEmail && is_string($context['guestEmail']) && $context['guestEmail'] !== '') {
            Notification::route('mail', $context['guestEmail'])->notify(
                new RegistrationCardLinkNotification(
                    propertyName: $context['propertyName'],
                    signingUrl: $url,
                    expiresAtFormatted: $expiresAt->setTimezone($context['timeZone'])->format('d M Y, H:i'),
                ),
            );
            $sent = true;
        }

        return new IssuedSigningLinkData(
            token: $plainToken,
            url: $url,
            expiresAt: $expiresAt->toIso8601String(),
            sentByEmail: $sent,
        );
    }
}
