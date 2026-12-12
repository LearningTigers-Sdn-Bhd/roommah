<?php

declare(strict_types=1);

namespace App\Http\Requests\Guests;

use App\Data\Guests\IdentityDocumentInputData;
use App\Enums\Guests\IdentityDocumentType;
use App\Models\Guests\GuestIdentityDocument;
use App\Services\Guests\CountryOptions;
use App\Services\Guests\IdentityNumber;
use App\Support\Input;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

final class IdentityDocumentRequest extends FormRequest
{
    public const int MAX_SCAN_KILOBYTES = 10240;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $cleaned = [];

        foreach (['type', 'issuing_country_code', 'expires_on'] as $field) {
            if ($this->exists($field)) {
                $cleaned[$field] = Input::optionalText($this->input($field));
            }
        }

        if ($this->exists('number')) {
            $rawNumber = Input::optionalText($this->input('number'));
            $cleaned['number'] = is_string($rawNumber)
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
        $scan = [
            'bail',
            'nullable',
            'file',
            'mimetypes:'.implode(',', GuestIdentityDocument::SCAN_MIME_TYPES),
            'max:'.self::MAX_SCAN_KILOBYTES,
        ];

        return [
            'type' => ['bail', 'required', 'string', Rule::enum(IdentityDocumentType::class)],
            'number' => [
                'bail',
                'required',
                'string',
                'min:4',
                'max:40',
                Rule::when($this->input('type') === IdentityDocumentType::MyKad->value, ['digits:12']),
            ],
            'issuing_country_code' => ['bail', 'nullable', 'string', Rule::in((new CountryOptions)->codes())],
            'expires_on' => ['bail', 'nullable', 'date_format:Y-m-d'],
            'front_scan' => $scan,
            'back_scan' => $scan,
            'remove_front_scan' => ['nullable', 'boolean'],
            'remove_back_scan' => ['nullable', 'boolean'],
        ];
    }

    public function toIdentityDocumentData(): IdentityDocumentInputData
    {
        return new IdentityDocumentInputData(
            type: IdentityDocumentType::from((string) $this->validated('type')),
            number: (string) $this->validated('number'),
            issuingCountryCode: is_string($this->validated('issuing_country_code')) && $this->validated('issuing_country_code') !== ''
                ? $this->validated('issuing_country_code')
                : null,
            expiresOn: is_string($this->validated('expires_on')) && $this->validated('expires_on') !== ''
                ? $this->validated('expires_on')
                : null,
        );
    }

    public function frontScan(): ?UploadedFile
    {
        $file = $this->file('front_scan');

        return $file instanceof UploadedFile ? $file : null;
    }

    public function backScan(): ?UploadedFile
    {
        $file = $this->file('back_scan');

        return $file instanceof UploadedFile ? $file : null;
    }

    /**
     * @return list<string>
     */
    public function removeScans(): array
    {
        return array_values(array_filter([
            $this->boolean('remove_front_scan') ? GuestIdentityDocument::FRONT_SCAN : null,
            $this->boolean('remove_back_scan') ? GuestIdentityDocument::BACK_SCAN : null,
        ]));
    }
}
