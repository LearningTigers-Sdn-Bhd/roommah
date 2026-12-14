<?php

declare(strict_types=1);

namespace App\Services\SelfCheckIn;

use App\Data\SelfCheckIn\GuestRegistrationData;
use App\Data\SelfCheckIn\GuestRegistrationTermsData;
use App\Enums\Guests\IdentityDocumentType;
use App\Enums\Property\Locale;
use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Enums\Registration\RegistrationCardStatus;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Registration\RegistrationCard;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Services\Registration\PropertyRegistrationCardRequirement;
use App\Services\Registration\RegistrationTermsResolver;
use App\Services\Registration\TermsRenderer;

final class StayRegistration
{
    public function __construct(
        private readonly PropertyRegistrationCardRequirement $requirement,
        private readonly RegistrationTermsResolver $terms,
        private readonly TermsRenderer $renderer,
    ) {}

    public function show(ReservationUnit $stay, ?Locale $locale): GuestRegistrationData
    {
        $stay->loadMissing(['property.settings', 'roomType']);
        $primary = $this->primary($stay);
        $guest = $primary === null ? null : $this->activeGuest($stay, $primary);
        $card = $primary === null ? null : $this->card($stay, $primary);
        $signed = $card?->status === RegistrationCardStatus::Signed;
        $missing = $this->requirement->isRequiredForCheckIn($stay->property)
            && $this->requirement->missingFor($stay, $stay->property)->contains(fn (UnitGuest $occupant): bool => ! $occupant->is_primary);
        $fields = $this->fields($stay);
        $requiresPhoto = $fields[RegistrationCardField::IdentityDocument->value] === FieldVisibility::Required;
        $resolved = $guest === null || $signed ? null : $this->terms->resolve($stay->property, $stay->roomType, $guest, $locale);
        $rendered = $resolved === null ? null : $this->renderer->render($resolved->terms->body, $this->renderer->valuesFor($stay->property));

        return new GuestRegistrationData(
            primarySigned: $signed,
            staffHelpRequired: $guest === null || $missing || (! $signed && $resolved === null),
            identityPhotoRequired: $requiresPhoto,
            identityReady: ! $requiresPhoto || ($guest !== null && $this->hasPhotos($this->document($card, $guest))),
            fields: array_map(static fn (FieldVisibility $visibility): string => $visibility->value, $fields),
            terms: $resolved === null ? null : new GuestRegistrationTermsData(
                id: $resolved->terms->id,
                version: $resolved->terms->version,
                locale: $resolved->locale,
                locales: $resolved->locales,
                html: $rendered['html'],
                items: $rendered['items'],
            ),
        );
    }

    public function guest(ReservationUnit $stay): ?Guest
    {
        $primary = $this->primary($stay);

        return $primary === null ? null : $this->activeGuest($stay, $primary);
    }

    public function identityReady(ReservationUnit $stay): bool
    {
        if ($this->fields($stay)[RegistrationCardField::IdentityDocument->value] !== FieldVisibility::Required) {
            return true;
        }

        $primary = $this->primary($stay);
        if ($primary === null) {
            return false;
        }

        $guest = $this->activeGuest($stay, $primary);

        return $guest !== null && $this->hasPhotos($this->document($this->card($stay, $primary), $guest));
    }

    public function primary(ReservationUnit $stay, bool $forUpdate = false): ?UnitGuest
    {
        $query = $stay->guests()->where('is_primary', true);

        return ($forUpdate ? $query->lockForUpdate() : $query)->first();
    }

    public function activeGuest(ReservationUnit $stay, UnitGuest $primary, bool $forUpdate = false): ?Guest
    {
        $query = $primary->guest()->where('property_id', $stay->property_id)->notMerged()->whereNull('anonymized_at');

        return ($forUpdate ? $query->lockForUpdate() : $query)->first();
    }

    public function card(ReservationUnit $stay, UnitGuest $primary, bool $forUpdate = false): ?RegistrationCard
    {
        $query = $primary->registrationCards()->where('property_id', $stay->property_id)
            ->whereIn('status', [RegistrationCardStatus::Draft, RegistrationCardStatus::Signed]);

        return ($forUpdate ? $query->lockForUpdate() : $query)->first();
    }

    public function document(?RegistrationCard $card, Guest $guest, bool $forUpdate = false): ?GuestIdentityDocument
    {
        if ($card?->identity_document_id === null) {
            return null;
        }

        $query = $guest->documents()->where('property_id', $guest->property_id)->whereKey($card->identity_document_id);

        return ($forUpdate ? $query->lockForUpdate() : $query)->first();
    }

    public function hasPhotos(?GuestIdentityDocument $document): bool
    {
        return $document !== null && $document->hasMedia(GuestIdentityDocument::FRONT_SCAN)
            && ($document->type !== IdentityDocumentType::MyKad || $document->hasMedia(GuestIdentityDocument::BACK_SCAN));
    }

    /** @return array<string, FieldVisibility> */
    public function fields(ReservationUnit $stay): array
    {
        $fields = RegistrationCardFieldSetting::query()
            ->where('property_id', $stay->property_id)->get()
            ->keyBy(static fn (RegistrationCardFieldSetting $setting): string => $setting->field->value);
        $visibility = [];

        foreach (RegistrationCardField::cases() as $field) {
            if (! $field->isDisplayOnly()) {
                $setting = $fields->get($field->value);
                $visibility[$field->value] = $setting === null ? $field->defaultVisibility() : $setting->visibility;
            }
        }

        return $visibility;
    }
}
