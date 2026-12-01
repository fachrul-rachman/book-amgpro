<?php

use App\Exceptions\InvalidImage;
use App\Support\ImageSanitizer;

function tempImage(string $type, int $width = 40, int $height = 30): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 200, 30, 30));
    $path = tempnam(sys_get_temp_dir(), 'img');

    match ($type) {
        'jpeg' => imagejpeg($image, $path),
        'png' => imagepng($image, $path),
        'webp' => imagewebp($image, $path),
        'gif' => imagegif($image, $path),
    };

    return $path;
}

it('re-encodes real images and reports their real type', function (string $type, string $mime, string $extension) {
    $result = ImageSanitizer::sanitize(tempImage($type), [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP]);

    expect($result->mime)->toBe($mime)
        ->and($result->extension)->toBe($extension)
        ->and(getimagesizefromstring($result->bytes)[2])->toBe(match ($type) {
            'jpeg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG, 'webp' => IMAGETYPE_WEBP,
        });
})->with([
    'jpeg' => ['jpeg', 'image/jpeg', 'jpg'],
    'png' => ['png', 'image/png', 'png'],
    'webp' => ['webp', 'image/webp', 'webp'],
]);

it('rejects types that are not allowed', function () {
    expect(fn () => ImageSanitizer::sanitize(tempImage('gif'), [IMAGETYPE_JPEG, IMAGETYPE_PNG]))
        ->toThrow(InvalidImage::class);
    expect(fn () => ImageSanitizer::sanitize(tempImage('webp'), [IMAGETYPE_JPEG, IMAGETYPE_PNG]))
        ->toThrow(InvalidImage::class);
});

it('rejects files that only pretend to be images', function () {
    $path = tempnam(sys_get_temp_dir(), 'txt');
    file_put_contents($path, '<?php echo "not an image";');

    expect(fn () => ImageSanitizer::sanitize($path, [IMAGETYPE_JPEG]))->toThrow(InvalidImage::class);
});

it('rejects a truncated image whose header looks fine', function () {
    $good = file_get_contents(tempImage('jpeg'));
    $path = tempnam(sys_get_temp_dir(), 'cut');
    file_put_contents($path, substr($good, 0, 30));

    expect(fn () => ImageSanitizer::sanitize($path, [IMAGETYPE_JPEG]))->toThrow(InvalidImage::class);
});

it('rejects huge dimensions before decoding anything', function () {
    // A PNG header that claims 6000 x 5000 pixels (30 MP). Only the header is read.
    $ihdr = pack('NN', 6000, 5000)."\x08\x02\x00\x00\x00";
    $path = tempnam(sys_get_temp_dir(), 'big');
    file_put_contents($path, "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr)));

    expect(fn () => ImageSanitizer::sanitize($path, [IMAGETYPE_PNG]))
        ->toThrow(InvalidImage::class, 'Resolusi gambar terlalu besar');
});
