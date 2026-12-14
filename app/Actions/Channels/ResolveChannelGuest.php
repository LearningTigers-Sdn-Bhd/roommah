<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Actions\Guests\CreateGuest;
use App\Enums\Guests\GuestMatchReason;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Guests\GuestMatcher;

/**
 * Resolves an existing guest when both name and contact/ID match, or creates a new guest record.
 */
final class ResolveChannelGuest
{
    public function __construct(
        private GuestMatcher $guestMatcher,
        private CreateGuest $createGuest,
    ) {}

    /**
     * @param  array{full_name: string, email: string|null, phone: string|null, country_code: string|null}  $details
     */
    public function __invoke(User $actor, Property $property, array $details): Guest
    {
        $phone = $this->guestMatcher->normalizePhone($details['phone'], $property);
        $matches = $this->guestMatcher->find($property, $details['full_name'], $details['email'], $phone);

        $match = array_find($matches, static function (array $candidate): bool {
            $hasName = in_array(GuestMatchReason::Name, $candidate['reasons'], true)
                || in_array(GuestMatchReason::NameAndBirthDate, $candidate['reasons'], true);

            $hasContact = in_array(GuestMatchReason::Email, $candidate['reasons'], true)
                || in_array(GuestMatchReason::Phone, $candidate['reasons'], true)
                || in_array(GuestMatchReason::IdNumber, $candidate['reasons'], true);

            return $hasName && $hasContact;
        });

        if ($match !== null) {
            return $match['guest'];
        }

        return ($this->createGuest)($actor, $property, array_filter([
            'full_name' => $details['full_name'],
            'email' => $details['email'],
            'phone' => $phone,
            'country_code' => $details['country_code'],
        ], static fn (mixed $value): bool => $value !== null));
    }
}
