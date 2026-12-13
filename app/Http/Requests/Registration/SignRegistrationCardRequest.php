<?php

declare(strict_types=1);

namespace App\Http\Requests\Registration;

use App\Data\Guests\IdentityDocumentInputData;
use App\Data\Registration\SignRegistrationCardData;
use App\Enums\Guests\Gender;
use App\Enums\Guests\IdentityDocumentType;
use App\Enums\Property\Locale;
use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Enums\Registration\RegistrationCardStatus;
use App\Models\Registration\RegistrationCard;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Services\Guests\CountryOptions;
use App\Services\Registration\SignatureValidator;
use App\Support\Input;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SignRegistrationCardRequest extends FormRequest
{
    private ?RegistrationCard $resolvedCard = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        foreach (['full_name', 'signer_name', 'vehicle_plate', 'remarks', 'phone', 'email', 'address_line1', 'address_line2', 'city', 'state', 'postal_code'] as $field) {
            if ($this->has($field)) {
                $merged[$field] = Input::optionalText($this->input($field));
            }
        }

        foreach (['nationality_code', 'country_code'] as $field) {
            if (is_string($this->input($field))) {
                $merged[$field] = strtoupper(trim($this->input($field)));
            }
        }
        if (is_string($this->input('identity.issuing_country_code'))) {
            $merged['identity'] = [...$this->input('identity'), 'issuing_country_code' => strtoupper(trim($this->input('identity.issuing_country_code')))];
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $card = $this->resolveCard();
        abort_unless($card instanceof RegistrationCard, 404);

        $card->loadMissing('unitGuest');

        /** @var array<string, FieldVisibility> $visibility */
        $visibility = RegistrationCardFieldSetting::query()
            ->where('property_id', $card->property_id)
            ->get()
            ->mapWithKeys(static fn (RegistrationCardFieldSetting $row): array => [$row->field->value => $row->visibility])
            ->all();

        $rules = [
            'full_name' => ['required', 'string', 'max:150'],
            'locale' => ['required', 'string', Rule::enum(Locale::class)],
            'ticks' => ['nullable', 'array', 'max:20'],
            'ticks.*' => ['integer', 'min:0', 'max:19'],
            'signer_name' => ['required', 'string', 'max:150'],
            'signature' => ['required', 'string', 'max:'.(SignatureValidator::MAX_ENCODED_CHARS + 64)],
            'expected_terms_id' => ['required', 'integer', 'min:1'],
        ];

        $this->addGuestFieldRules($rules, $visibility);
        $this->addStayAndIdentityRules($rules, $visibility, $card);

        return $rules;
    }

    public function toSignData(): SignRegistrationCardData
    {
        $validated = $this->validated();

        $profileKeys = [
            'full_name', 'nationality_code', 'date_of_birth', 'gender', 'phone', 'email',
            'address_line1', 'address_line2', 'city', 'state', 'postal_code', 'country_code',
        ];
        $profile = array_intersect_key($validated, array_flip($profileKeys));

        if (isset($profile['nationality_code']) && is_string($profile['nationality_code'])) {
            $profile['nationality_code'] = strtoupper($profile['nationality_code']);
        }

        if (isset($profile['country_code']) && is_string($profile['country_code'])) {
            $profile['country_code'] = strtoupper($profile['country_code']);
        }

        $identityInput = null;

        if (isset($validated['identity']['type'], $validated['identity']['number'])) {
            $identityInput = new IdentityDocumentInputData(
                type: IdentityDocumentType::from((string) $validated['identity']['type']),
                number: (string) $validated['identity']['number'],
                issuingCountryCode: is_string($validated['identity']['issuing_country_code'] ?? null)
                    ? strtoupper($validated['identity']['issuing_country_code'])
                    : null,
                expiresOn: is_string($validated['identity']['expires_on'] ?? null)
                    ? $validated['identity']['expires_on']
                    : null,
            );
        }

        return new SignRegistrationCardData(
            profile: $profile,
            identity: $identityInput,
            identityDocumentId: isset($validated['identity_document_id']) ? (int) $validated['identity_document_id'] : null,
            vehiclePlate: is_string($validated['vehicle_plate'] ?? null) ? $validated['vehicle_plate'] : null,
            remarks: is_string($validated['remarks'] ?? null) ? $validated['remarks'] : null,
            marketingConsent: (bool) ($validated['marketing_consent'] ?? false),
            locale: Locale::from((string) $validated['locale']),
            ticks: array_values(array_map(intval(...), is_array($validated['ticks'] ?? null) ? $validated['ticks'] : [])),
            signature: (string) $validated['signature'],
            signerName: (string) $validated['signer_name'],
            expectedTermsId: isset($validated['expected_terms_id']) ? (int) $validated['expected_terms_id'] : null,
        );
    }

    public function resolveCard(): ?RegistrationCard
    {
        if ($this->resolvedCard instanceof RegistrationCard) {
            return $this->resolvedCard;
        }

        $bound = $this->route('registrationCard');

        if ($bound instanceof RegistrationCard) {
            return $this->resolvedCard = $bound;
        }

        $token = $this->route('token');

        if (! is_string($token) || $token === '') {
            return null;
        }

        return $this->resolvedCard = RegistrationCard::query()
            ->where('signing_token_hash', hash('sha256', $token))
            ->where('status', RegistrationCardStatus::Draft->value)
            ->where('signing_token_expires_at', '>', now())
            ->first();
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  array<string, FieldVisibility>  $visibility
     */
    private function addGuestFieldRules(array &$rules, array $visibility): void
    {
        $scalarFields = [
            RegistrationCardField::Nationality->value => ['nationality_code', ['string', Rule::in((new CountryOptions)->codes())]],
            RegistrationCardField::DateOfBirth->value => ['date_of_birth', ['date', 'before_or_equal:today']],
            RegistrationCardField::Gender->value => ['gender', ['string', Rule::enum(Gender::class)]],
            RegistrationCardField::Phone->value => ['phone', ['string', 'max:30']],
            RegistrationCardField::Email->value => ['email', ['email', 'max:150']],
        ];

        foreach ($scalarFields as $cardField => [$inputName, $typeRules]) {
            $vis = $visibility[$cardField] ?? FieldVisibility::Hidden;

            if ($vis !== FieldVisibility::Hidden) {
                $rules[$inputName] = [$vis === FieldVisibility::Required ? 'required' : 'nullable', ...$typeRules];
            }
        }

        $addressVis = $visibility[RegistrationCardField::Address->value] ?? FieldVisibility::Hidden;

        if ($addressVis !== FieldVisibility::Hidden) {
            $rules['address_line1'] = [$addressVis === FieldVisibility::Required ? 'required' : 'nullable', 'string', 'max:200'];
            $rules['address_line2'] = ['nullable', 'string', 'max:200'];
            $rules['city'] = ['nullable', 'string', 'max:100'];
            $rules['state'] = ['nullable', 'string', 'max:100'];
            $rules['postal_code'] = ['nullable', 'string', 'max:20'];
            $rules['country_code'] = ['nullable', 'string', Rule::in((new CountryOptions)->codes())];
        }
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  array<string, FieldVisibility>  $visibility
     */
    private function addStayAndIdentityRules(array &$rules, array $visibility, RegistrationCard $card): void
    {
        $plateVis = $visibility[RegistrationCardField::VehiclePlate->value] ?? FieldVisibility::Hidden;

        if ($plateVis !== FieldVisibility::Hidden) {
            $rules['vehicle_plate'] = [$plateVis === FieldVisibility::Required ? 'required' : 'nullable', 'string', 'max:20'];
        }

        $remarksVis = $visibility[RegistrationCardField::Remarks->value] ?? FieldVisibility::Hidden;

        if ($remarksVis !== FieldVisibility::Hidden) {
            $rules['remarks'] = [$remarksVis === FieldVisibility::Required ? 'required' : 'nullable', 'string', 'max:500'];
        }

        if (($visibility[RegistrationCardField::MarketingConsent->value] ?? FieldVisibility::Hidden) !== FieldVisibility::Hidden) {
            $rules['marketing_consent'] = ['nullable', 'boolean'];
        }

        $idVis = $visibility[RegistrationCardField::IdentityDocument->value] ?? FieldVisibility::Hidden;

        if ($idVis !== FieldVisibility::Hidden) {
            $needed = $idVis === FieldVisibility::Required;
            $hasNew = is_string($this->input('identity.number')) && trim((string) $this->input('identity.number')) !== '';
            $hasExisting = $this->filled('identity_document_id');

            $rules['identity_document_id'] = [
                'bail',
                $needed && ! $hasNew ? 'required' : 'nullable',
                'integer', 'min:1', 'max:'.PHP_INT_MAX,
                Rule::exists('guest_identity_documents', 'id')
                    ->where('property_id', $card->property_id)
                    ->where('guest_id', $card->unitGuest->guest_id),
            ];
            $rules['identity'] = ['nullable', 'array'];
            $rules['identity.type'] = [$needed && ! $hasExisting ? 'required' : 'required_with:identity', 'string', Rule::enum(IdentityDocumentType::class)];
            $rules['identity.number'] = [$needed && ! $hasExisting ? 'required' : 'required_with:identity', 'string', 'max:50'];
            $rules['identity.issuing_country_code'] = ['nullable', 'string', Rule::in((new CountryOptions)->codes())];
            $rules['identity.expires_on'] = ['nullable', 'date'];
        }
    }
}
