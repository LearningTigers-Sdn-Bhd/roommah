<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\ActionRefused;
use RuntimeException;
use Spatie\Image\Enums\ImageDriver;
use Spatie\Image\Exceptions\CouldNotLoadImage;
use Spatie\Image\Image;

/**
 * Re-encodes an uploaded photo so no camera metadata reaches storage. Guests see these
 * photos, and a JPEG can carry the exact place it was taken. The decoder applies the
 * EXIF rotation while loading, so the saved picture is upright and no longer needs it.
 */
final class PhotoSanitizer
{
    /**
     * Write a clean copy of the image and return its path. The caller deletes it.
     */
    public function sanitize(string $sourcePath, string $extension): string
    {
        $target = tempnam(sys_get_temp_dir(), 'rm-photo-');

        if ($target === false) {
            throw new RuntimeException('Could not create a temporary file for the image.');
        }

        @unlink($target);
        $target .= '.'.$extension;

        try {
            // GD writes no metadata. Imagick would keep it, so never let the server choose.
            Image::useImageDriver(ImageDriver::Gd)
                ->loadFile($sourcePath)
                ->quality(85)
                ->save($target);
        } catch (CouldNotLoadImage) {
            throw ActionRefused::because(
                __('The photo is damaged and could not be opened. Choose another file.'),
                'invalid_image_content',
            );
        }

        return $target;
    }
}
