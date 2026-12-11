<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * A real JPEG carrying EXIF GPS coordinates, for the photo cleaning tests. The phone
 * that took it recorded where it stood; nothing after upload may keep that.
 */
final class GpsJpeg
{
    public static function write(string $path, int $width = 40, int $height = 20): void
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 40, 120, 200));
        ob_start();
        imagejpeg($image, null, 90);
        $jpeg = (string) ob_get_clean();

        // Insert the EXIF block right after the JPEG start-of-image marker.
        file_put_contents($path, substr($jpeg, 0, 2).self::exifApp1().substr($jpeg, 2));
    }

    private static function exifApp1(): string
    {
        $tiff = 'II'.pack('v', 42).pack('V', 8);

        // IFD0: orientation 6 (rotate 90° clockwise) and a pointer to the GPS IFD.
        $ifd0 = pack('v', 2)
            .pack('v', 0x0112).pack('v', 3).pack('V', 1).pack('v', 6)."\0\0"
            .pack('v', 0x8825).pack('v', 4).pack('V', 1).pack('V', 38)
            .pack('V', 0);

        // GPS IFD: latitude reference N and 5°58'0".
        $gps = pack('v', 2)
            .pack('v', 0x0001).pack('v', 2).pack('V', 2).'N'.str_repeat("\0", 3)
            .pack('v', 0x0002).pack('v', 5).pack('V', 3).pack('V', 68)
            .pack('V', 0);

        $values = pack('V', 5).pack('V', 1)
            .pack('V', 58).pack('V', 1)
            .pack('V', 0).pack('V', 1);

        $payload = "Exif\0\0".$tiff.$ifd0.$gps.$values;

        return "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
    }
}
