<?php

declare(strict_types=1);

use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\Fingerprint;
use Tekkenking\Documan\ImageResizer;

/*
|--------------------------------------------------------------------------
| Image fingerprints, and cropping around a point
|--------------------------------------------------------------------------
*/

/**
 * A picture with some structure: a gradient with a dark block. $seed moves
 * the block, so two seeds give two different pictures.
 */
function patternImage(int $width, int $height, int $seed = 1, string $format = 'jpeg', int $quality = 90): string
{
    $image = imagecreatetruecolor($width, $height);
    for ($x = 0; $x < $width; $x++) {
        imagefilledrectangle($image, $x, 0, $x, $height, (int) imagecolorallocate($image, (int) (255 * $x / $width), 120, 200));
    }
    $block = ($seed * 37) % 60;
    imagefilledrectangle($image, (int) ($width * $block / 100), (int) ($height * 0.2), (int) ($width * ($block + 30) / 100), (int) ($height * 0.7), (int) imagecolorallocate($image, 20, 20, 20));

    $path = tempnam(sys_get_temp_dir(), 'documan_pattern_').'.'.$format;
    $format === 'png' ? imagepng($image, $path) : imagejpeg($image, $path, $quality);
    imagedestroy($image);

    return $path;
}

it('gives a resized, re-saved copy the same fingerprint, near enough', function () {
    $original = Fingerprint::of(patternImage(1200, 800));
    $copy = Fingerprint::of(patternImage(600, 400, quality: 40));
    $png = Fingerprint::of(patternImage(900, 600, format: 'png'));

    expect($original)->toMatch('/^[0-9a-f]{16}$/')
        ->and(Fingerprint::similar($original, $copy))->toBeTrue()
        ->and(Fingerprint::similar($original, $png))->toBeTrue();
});

it('tells different pictures apart', function () {
    $a = Fingerprint::of(patternImage(800, 600, seed: 1));
    $b = Fingerprint::of(patternImage(800, 600, seed: 2));

    expect(Fingerprint::distance($a, $b))->toBeGreaterThan(Fingerprint::TOLERANCE);
});

it('refuses a fingerprint that is not one', function () {
    Fingerprint::distance('abc', '0123456789abcdef');
})->throws(DocumanException::class, '16 hex characters');

/*
| Cropping
*/

/** Left half red, right half blue. */
function halfAndHalf(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height, (int) imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, intdiv($width, 2), 0, $width, $height, (int) imagecolorallocate($image, 0, 0, 255));
    $path = tempnam(sys_get_temp_dir(), 'documan_halves_').'.png';
    imagepng($image, $path);
    imagedestroy($image);

    return $path;
}

/** The size, and whether the middle pixel is red, of a crop made by either engine. */
function cropOf(string $source, int $width, int $height, float $focusX, bool $imagick): array
{
    $resizer = new class('local') extends ImageResizer {
        public function plan(string $path, int $width, int $height): array
        {
            [$w, $h] = getimagesize($path);

            return $this->gdPlan($w, $h, $width, $height);
        }

        public function window(string $path, int $width, int $height): array
        {
            [$w, $h] = getimagesize($path);

            return $this->cropWindow($w, $h, $width, $height);
        }
    };
    $resizer->cropAround($focusX, 0.5);

    if ($imagick) {
        $image = new Imagick($source);
        [$sw, $sh, $x, $y, $cw, $ch] = $resizer->window($source, $width, $height);
        $image->resizeImage($sw, $sh, Imagick::FILTER_LANCZOS, 1);
        $image->cropImage($cw, $ch, $x, $y);
        $red = $image->getImagePixelColor(intdiv($cw, 2), intdiv($ch, 2))->getColor()['r'] > 200;

        return [$cw, $ch, $red];
    }

    [$tw, $th, $fx, $fy, $fw, $fh] = $resizer->plan($source, $width, $height);
    $src = imagecreatefrompng($source);
    $dst = imagecreatetruecolor($tw, $th);
    imagecopyresampled($dst, $src, 0, 0, $fx, $fy, $tw, $th, $fw, $fh);
    $red = ((imagecolorat($dst, intdiv($tw, 2), intdiv($th, 2)) >> 16) & 0xFF) > 200;

    return [$tw, $th, $red];
}

it('fills the box and keeps the focus point in view, with Imagick and with GD', function (bool $imagick) {
    if ($imagick && !extension_loaded('imagick')) {
        $this->markTestSkipped('Imagick is not installed.');
    }
    $source = halfAndHalf(800, 400);

    expect(cropOf($source, 200, 200, 0.1, $imagick))->toBe([200, 200, true])
        ->and(cropOf($source, 200, 200, 0.9, $imagick))->toBe([200, 200, false]);
})->with(['Imagick' => true, 'GD' => false]);

it('never enlarges a small image to crop it, only cuts it to shape', function () {
    $resizer = new class('local') extends ImageResizer {
        public function window(int $w, int $h, int $width, int $height): array
        {
            return $this->cropWindow($w, $h, $width, $height);
        }
    };

    [$scaledWidth, $scaledHeight, , , $cropWidth, $cropHeight] = $resizer->window(120, 60, 400, 400);

    expect([$scaledWidth, $scaledHeight, $cropWidth, $cropHeight])->toBe([120, 60, 60, 60]);
});
