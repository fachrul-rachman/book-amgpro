<?php

namespace App\Support;

use App\Exceptions\InvalidImage;

/**
 * Accepts only real JPEG/PNG/WebP images (checked on decoded content, not the file name),
 * and re-encodes them. Re-encoding drops metadata (EXIF/GPS) and any payload hidden in the file.
 */
final class ImageSanitizer
{
    /** Keeps GD memory bounded (about 4 bytes per pixel). */
    private const MAX_PIXELS = 25_000_000;

    /**
     * @param  list<int>  $allowed  IMAGETYPE_* constants
     *
     * @throws InvalidImage
     */
    public static function sanitize(string $path, array $allowed): SanitizedImage
    {
        $info = @getimagesize($path);

        if ($info === false || ! in_array($info[2], $allowed, true)) {
            throw new InvalidImage('File harus berupa gambar yang valid.');
        }

        if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new InvalidImage('Resolusi gambar terlalu besar. Perkecil gambar lalu coba lagi.');
        }

        $image = @imagecreatefromstring((string) file_get_contents($path));

        if ($image === false) {
            throw new InvalidImage('File harus berupa gambar yang valid.');
        }

        if ($info[2] === IMAGETYPE_JPEG) {
            $image = self::applyOrientation($image, $path);
        }

        ob_start();

        match ($info[2]) {
            IMAGETYPE_JPEG => imagejpeg($image, null, 90),
            IMAGETYPE_PNG => self::encodePng($image),
            default => imagewebp($image, null, 90),
        };

        $bytes = (string) ob_get_clean();

        return match ($info[2]) {
            IMAGETYPE_JPEG => new SanitizedImage($bytes, 'image/jpeg', 'jpg'),
            IMAGETYPE_PNG => new SanitizedImage($bytes, 'image/png', 'png'),
            default => new SanitizedImage($bytes, 'image/webp', 'webp'),
        };
    }

    /** Phone photos carry rotation in EXIF; bake it in before the metadata is dropped. */
    private static function applyOrientation(\GdImage $image, string $path): \GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    private static function encodePng(\GdImage $image): void
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagepng($image, null, 6);
    }
}
