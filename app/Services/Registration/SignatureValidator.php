<?php

declare(strict_types=1);

namespace App\Services\Registration;

use GdImage;

/**
 * Hardened PNG signature decoder and validator.
 * Rejects oversized payloads before base64 decoding, checks PNG magic and IHDR dimensions
 * before GD allocation (stopping decompression bombs), and verifies full PNG decodeability.
 */
final class SignatureValidator
{
    public const string PNG_PREFIX = 'data:image/png;base64,';

    public const int MAX_DECODED_BYTES = 1_000_000;

    public const int MAX_ENCODED_CHARS = 1_333_340;

    public const int MAX_DIMENSION = 4000;

    public const int MAX_PIXELS = 8_000_000;

    private const string PNG_MAGIC = "\x89PNG\r\n\x1a\n";

    public function validate(string $dataUrl): ?ValidatedSignature
    {
        if (! str_starts_with($dataUrl, self::PNG_PREFIX)) {
            return null;
        }

        $encoded = substr($dataUrl, strlen(self::PNG_PREFIX));

        if ($encoded === '' || strlen($encoded) > self::MAX_ENCODED_CHARS) {
            return null;
        }

        $bytes = base64_decode($encoded, true);

        if ($bytes === false || strlen($bytes) < 24 || strlen($bytes) > self::MAX_DECODED_BYTES) {
            return null;
        }

        if (! str_starts_with($bytes, self::PNG_MAGIC) || substr($bytes, 12, 4) !== 'IHDR') {
            return null;
        }

        /** @var array{width: int, height: int}|false $ihdr */
        $ihdr = unpack('Nwidth/Nheight', substr($bytes, 16, 8));

        if ($ihdr === false) {
            return null;
        }

        $width = $ihdr['width'];
        $height = $ihdr['height'];

        if (
            $width < 1
            || $height < 1
            || $width > self::MAX_DIMENSION
            || $height > self::MAX_DIMENSION
            || ($width * $height) > self::MAX_PIXELS
        ) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);

        if ($info === false || $info[2] !== IMAGETYPE_PNG || $info[0] !== $width || $info[1] !== $height) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            return null;
        }

        if (imagesx($image) !== $width || imagesy($image) !== $height) {
            return null;
        }

        return new ValidatedSignature(
            bytes: $bytes,
            sha256: hash('sha256', $bytes),
            width: $width,
            height: $height,
            sizeBytes: strlen($bytes),
        );
    }
}
