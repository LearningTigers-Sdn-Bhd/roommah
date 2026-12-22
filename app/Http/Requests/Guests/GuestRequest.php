<?php

declare(strict_types=1);

namespace App\Http\Requests\Guests;

use App\Data\Guests\IdentityDocumentInputData;
use App\Enums\Guests\IdentityDocumentType;
use App\Enums\Staff\PermissionEnum;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Services\Guests\CountryOptions;
use App\Services\Guests\IdentityNumber;
use App\Support\Input;
use App\Support\SupportViewer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use LogicException;

final class GuestRequest extends FormRequest
{
    public function authorize(): bool
    {
        $hasIdentityFields = $this->filled('identity_number')
            || $this->filled('identity_document_id')
            || $this->filled('identity_type')
            || $this->filled('identity_country_code')
            || $this->hasFile('identity_photo');

        if (! $hasIdentityFields) {
            return true;
        }

        // Support sessions never touch guest ID documents (D-053).
        return ! $this->attributes->has(SupportViewer::ATTRIBUTE)
            && $this->user()?->can(PermissionEnum::GuestsViewDocuments->value) === true;
    }

    protected function prepareForValidation(): void
    {
        $cleaned = [];

        foreach ([...GuestProfileRules::FIELDS, 'identity_type', 'identity_country_code'] as $field) {
            if ($this->exists($field)) {
                $cleaned[$field] = Input::optionalText($this->input($field));
            }
        }

        if ($this->exists('identity_number')) {
            $rawNumber = Input::optionalText($this->input('identity_number'));
            $cleaned['identity_number'] = is_string($rawNumber)
                ? (new IdentityNumber)->normalize($rawNumber)
                : $rawNumber;
        }

        if ($cleaned !== []) {
            $this->merge($cleaned);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $guestId = $this->identityGuestId();
        $propertyId = $this->property()->id;

        return [
            ...GuestProfileRules::for($this->phoneRegion()),
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['bail', 'required', 'string', 'max:50'],
            'identity_document_id' => [
                'bail',
                'nullable',
                'integer',
                Rule::exists('guest_identity_documents', 'id')
                    ->where('property_id', $propertyId)
                    ->where('guest_id', $guestId ?? 0),
            ],
            'identity_number' => [
                'bail',
                'nullable',
                'required_with:identity_photo,identity_document_id',
                'string',
                'min:4',
                'max:40',
                Rule::when($this->input('identity_type', IdentityDocumentType::MyKad->value) === IdentityDocumentType::MyKad->value, ['digits:12']),
            ],
            'identity_type' => ['bail', 'required_with:identity_number', 'nullable', 'string', Rule::enum(IdentityDocumentType::class)],
            'identity_country_code' => ['bail', 'nullable', 'string', Rule::in((new CountryOptions)->codes())],
            'identity_photo' => ['bail', 'nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.IdentityDocumentRequest::MAX_SCAN_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'identity_number.required_with' => "The ID number can't be left blank. To remove this ID, use the remove action.",
        ];
    }

    /**
     * The profile fields for the model, with the phone number in E.164.
     *
     * @return array<string, mixed>
     */
    public function profileAttributes(): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->safe()->except([
            'tags',
            'identity_document_id',
            'identity_number',
            'identity_type',
            'identity_country_code',
            'identity_photo',
        ]);

        return GuestProfileRules::attributes($validated, $this->phoneRegion());
    }

    /**
     * @return list<string>
     */
    public function tagNames(): array
    {
        /** @var array<int|string, string> $tags */
        $tags = $this->validated('tags') ?? [];

        return array_values($tags);
    }

    public function identityData(): ?IdentityDocumentInputData
    {
        $number = $this->validated('identity_number');

        if (! is_string($number) || $number === '') {
            return null;
        }

        return new IdentityDocumentInputData(
            type: IdentityDocumentType::from((string) $this->validated('identity_type')),
            number: $number,
            issuingCountryCode: is_string($this->validated('identity_country_code')) && $this->validated('identity_country_code') !== ''
                ? $this->validated('identity_country_code')
                : null,
            expiresOn: null,
        );
    }

    public function identityDocumentId(): ?int
    {
        return $this->filled('identity_document_id') ? $this->integer('identity_document_id') : null;
    }

    public function identityPhoto(): ?UploadedFile
    {
        $file = $this->file('identity_photo');

        return $file instanceof UploadedFile ? $file : null;
    }

    private function identityGuestId(): ?int
    {
        $guest = $this->route('guest');

        return $guest instanceof Guest ? $guest->id : null;
    }

    private function phoneRegion(): string
    {
        return $this->property()->country_code ?? 'MY';
    }

    private function property(): Property
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
    }
}
