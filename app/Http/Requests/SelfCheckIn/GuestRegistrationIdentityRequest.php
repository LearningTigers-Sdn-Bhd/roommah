<?php

declare(strict_types=1);

namespace App\Http\Requests\SelfCheckIn;

use App\Data\Guests\IdentityDocumentInputData;
use App\Enums\Guests\IdentityDocumentType;
use App\Services\Guests\CountryOptions;
use App\Services\Guests\IdentityNumber;
use Closure;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use SensitiveParameter;

final class GuestRegistrationIdentityRequest extends GuestRegistrationRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $scan = ['bail', 'nullable', 'file', 'max:5120', $this->validateImage(...)];
        $myKad = $this->getInputSource()->get('type') === IdentityDocumentType::MyKad->value;

        return [
            'type' => ['required', 'string', Rule::enum(IdentityDocumentType::class)],
            'number' => ['bail', 'required', 'string', 'max:50', $myKad ? 'regex:/\A(?:[0-9]{12}|[0-9]{6}[ -][0-9]{2}[ -][0-9]{4})\z/' : 'regex:/\A(?=(?:[^A-Za-z0-9]*[A-Za-z0-9]){4})[A-Za-z0-9 -]+\z/'],
            'issuing_country_code' => ['nullable', 'string', Rule::in($myKad ? ['MY'] : app(CountryOptions::class)->codes())],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'front_scan' => $scan,
            'back_scan' => $scan,
            'identity_document_id' => ['missing'],
        ];
    }

    public function document(): IdentityDocumentInputData
    {
        return new IdentityDocumentInputData(
            type: IdentityDocumentType::from($this->validated('type')),
            number: app(IdentityNumber::class)->normalize($this->validated('number')),
            issuingCountryCode: $this->validated('issuing_country_code'),
            expiresOn: $this->validated('expires_on'),
        );
    }

    private function validateImage(string $attribute, #[SensitiveParameter] UploadedFile $file, Closure $fail): void
    {
        $path = $file->getPathname();
        $info = @getimagesize($path);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || min($info[0], $info[1]) < 1 || max($info[0], $info[1]) > 4096 || $info[0] * $info[1] > 8_000_000
            || $file->getMimeType() !== $info['mime']) {
            $fail(__('Upload a valid JPEG, PNG, or WebP image up to 4096 pixels per side and 8 megapixels.'));

            return;
        }

        $decoded = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        };

        if (! $decoded instanceof GdImage || imagesx($decoded) !== $info[0] || imagesy($decoded) !== $info[1]) {
            $fail(__('The image cannot be read. Upload another image.'));
        }
    }
}
