<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardHeader;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCard;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Models\Registration\RegistrationCardTerms;
use App\Services\Guests\CountryOptions;
use Carbon\CarbonInterface;

/**
 * Builds the frozen document snapshot captured at signing time.
 * Once stored, a signed card never depends on mutable guest, room, rate, setting, or terms rows.
 */
final class RegistrationCardSnapshot
{
    public function __construct(
        private TermsRenderer $renderer,
        private CountryOptions $countries,
        private RegistrationCardStay $stay,
    ) {}

    /**
     * @param  list<int>  $ticks
     */
    public function ticksCover(string $body, array $ticks): bool
    {
        $required = array_keys($this->renderer->items($body));
        $ticked = array_values(array_unique($ticks));
        sort($ticked);

        return $required === $ticked;
    }

    /**
     * @param  array<string, string>|null  $stay
     * @param  list<int>  $ticks
     * @return array<string, mixed>
     */
    public function build(
        Property $property,
        RegistrationCard $card,
        Guest $guest,
        ?GuestIdentityDocument $document,
        RegistrationCardTerms $terms,
        ?array $stay,
        array $ticks,
        string $signerName,
        CarbonInterface $signedAt,
        string $signatureSha256,
    ): array {
        $property->loadMissing('settings');
        $resolvedStay = $stay ?? $this->stay->valuesFor($card->unitGuest, $property);
        $values = $this->renderer->valuesFor($property);
        $rendered = $this->renderer->render($terms->body, $values);

        return [
            'locale' => $terms->locale->value,
            'header' => ($property->settings->registration_card_header ?? RegistrationCardHeader::Compact)->value,
            'property_name' => $property->name,
            'guest_id' => $guest->id,
            'fields' => $this->fields($property, $card, $guest, $document, $resolvedStay),
            'terms' => [
                'document_id' => $terms->terms_document_id,
                'id' => $terms->id,
                'version' => $terms->version,
                'locale' => $terms->locale->value,
                'text' => $rendered['text'],
                'html' => $rendered['html'],
                'parts' => array_map(
                    static fn (array $part): array => [
                        'html' => $part['html'],
                        'positions' => array_column($part['items'], 'position'),
                    ],
                    $this->renderer->parts($terms->body, $values),
                ),
                'items' => array_map(
                    static fn (array $item): array => [
                        ...$item,
                        'ticked_at' => in_array($item['position'], $ticks, true) ? $signedAt->toIso8601String() : null,
                    ],
                    $rendered['items'],
                ),
            ],
            'consent' => [
                'marketing_consent_at' => $guest->marketing_consent_at?->toIso8601String(),
                'checklist_positions' => $ticks,
            ],
            'signature_sha256' => $signatureSha256,
            'signer_name' => $signerName,
            'signed_at' => $signedAt->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, string>  $stay
     * @return list<array{field: string, label: string, value: string}>
     */
    public function fields(
        Property $property,
        RegistrationCard $card,
        Guest $guest,
        ?GuestIdentityDocument $document,
        array $stay,
    ): array {
        $visible = RegistrationCardFieldSetting::query()
            ->where('property_id', $property->id)
            ->ordered()
            ->get()
            ->filter(static fn (RegistrationCardFieldSetting $setting): bool => $setting->visibility !== FieldVisibility::Hidden);

        $guestValues = $this->guestValues($guest, $document, $card);
        $fields = [];

        foreach ($visible as $setting) {
            $key = $setting->field->value;
            $value = $guestValues[$key] ?? $stay[$key] ?? null;

            if ($value !== null && $value !== '') {
                $fields[] = [
                    'field' => $key,
                    'label' => $setting->field->label(),
                    'value' => $value,
                ];
            }
        }

        return $fields;
    }

    /**
     * @return array<string, string>
     */
    private function guestValues(Guest $guest, ?GuestIdentityDocument $document, RegistrationCard $card): array
    {
        $address = array_filter([
            $guest->address_line1,
            $guest->address_line2,
            $guest->postal_code,
            $guest->city,
            $guest->state,
            $this->countries->name($guest->country_code),
        ]);

        return array_filter([
            'full_name' => $guest->full_name,
            'nationality' => $this->countries->name($guest->nationality_code),
            'identity_document' => $document === null ? null : $document->type->label().' '.$document->maskedNumber(),
            'date_of_birth' => $guest->date_of_birth?->format('d M Y'),
            'gender' => $guest->gender?->label(),
            'address' => implode(', ', $address),
            'phone' => $guest->phone,
            'email' => $guest->email,
            'vehicle_plate' => $card->vehicle_plate,
            'remarks' => $card->remarks,
            'marketing_consent' => $guest->marketing_consent_at === null ? null : (string) __('Yes'),
        ], static fn (?string $value): bool => $value !== null && $value !== '');
    }
}
