<?php

declare(strict_types=1);

namespace App\Services\Property;

use App\Exceptions\ActionRefused;
use finfo;
use Illuminate\Http\UploadedFile;

/**
 * Verifies real image content before storing media, refusing SVG and spoofed files.
 */
final class PropertyMediaValidator
{
    public const int LOGO_MAX_BYTES = 1024 * 1024; // 1 MB

    public const int PHOTO_MAX_BYTES = 5 * 1024 * 1024; // 5 MB

    /** A small compressed file can unpack to gigabytes of pixels. */
    public const int MAX_PIXELS = 24_000_000;

    /** @var array<string, string> */
    private const array LOGO_MIME_EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
    ];

    /** @var array<string, string> */
    private const array PHOTO_MIME_EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    /**
     * Validate a logo file and return its safe extension (png or jpg).
     */
    public function validateLogo(UploadedFile $file): string
    {
        return $this->validateImage($file, self::LOGO_MIME_EXTENSIONS, self::LOGO_MAX_BYTES, '1 MB', 'PNG or JPEG');
    }

    /**
     * Validate a property photo file and return its safe extension (png, jpg or webp).
     */
    public function validatePhoto(UploadedFile $file): string
    {
        return $this->validateImage($file, self::PHOTO_MIME_EXTENSIONS, self::PHOTO_MAX_BYTES, '5 MB', 'PNG, JPEG or WebP');
    }

    /**
     * @param  array<string, string>  $allowedMimeToExt
     */
    private function validateImage(
        UploadedFile $file,
        array $allowedMimeToExt,
        int $maxBytes,
        string $maxLabel,
        string $typesLabel,
    ): string {
        $path = $file->getRealPath();

        if ($path === false || ! is_file($path)) {
            throw ActionRefused::because(__('The uploaded file could not be read. Upload it again.'), 'invalid_image');
        }

        $size = filesize($path);

        if ($size === false || $size <= 0 || $size > $maxBytes) {
            throw ActionRefused::because(
                __('The image exceeds the :limit limit. Upload a smaller file.', ['limit' => $maxLabel]),
                'image_too_large',
            );
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($path);

        if (! is_string($detectedMime) || ! array_key_exists($detectedMime, $allowedMimeToExt)) {
            throw ActionRefused::because(
                __('Only :types images are allowed. SVG and other files are not supported.', ['types' => $typesLabel]),
                'unsupported_image_type',
            );
        }

        $imageInfo = @getimagesize($path);

        if ($imageInfo === false || $imageInfo['mime'] !== $detectedMime) {
            throw ActionRefused::because(
                __('The file is not a valid :types image. Choose another file.', ['types' => $typesLabel]),
                'invalid_image_content',
            );
        }

        if ($imageInfo[0] * $imageInfo[1] > self::MAX_PIXELS) {
            throw ActionRefused::because(
                __('This image is larger than :megapixels megapixels. Resize it and upload it again.', ['megapixels' => (int) (self::MAX_PIXELS / 1_000_000)]),
                'image_too_many_pixels',
            );
        }

        return $allowedMimeToExt[$detectedMime];
    }
}
