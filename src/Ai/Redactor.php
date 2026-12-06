<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Tekkenking\Documan\ImageResizer;

/**
 * A copy of an image with areas blacked out, upright and with no hidden
 * data, stored on the disk or saved to a local path. Each box is padded,
 * since a model's boxes can be a little small. The original is left as it is.
 */
final class Redactor extends ImageResizer
{
    /**
     * Store the copy on the disk as $target.
     *
     * @param array<int, array{x: float, y: float, width: float, height: float}> $areas Fractions of the upright image.
     * @param float $padding Added on every side, as a fraction of the image's width and height.
     */
    public function store(string $sourcePath, string $target, array $areas, float $padding = 0.02): void
    {
        if ($this->useImagick) {
            $image = $this->blackOutWithImagick($sourcePath, $areas, $padding);
            $this->finish($image, fn () => $this->storeImagickImage($image, $target));

            return;
        }

        [$image, $type] = $this->blackOutWithGd($sourcePath, $areas, $padding);
        $this->finish($image, fn () => $this->storeGdImage($image, $type, $target));
    }

    /**
     * Save the copy to a local file at $path, in the source's format.
     *
     * @param array<int, array{x: float, y: float, width: float, height: float}> $areas
     */
    public function saveAs(string $sourcePath, string $path, array $areas, float $padding = 0.02): void
    {
        $quality = (int) config('documan.imageQuality', 90);
        if ($this->useImagick) {
            $image = $this->blackOutWithImagick($sourcePath, $areas, $padding);
            $this->finish($image, function () use ($image, $path, $quality) {
                $image->setImageCompressionQuality($quality);
                $image->writeImage($path);
            });

            return;
        }

        [$image, $type] = $this->blackOutWithGd($sourcePath, $areas, $padding);
        $this->finish($image, fn () => $this->writeGdImageToPath($image, $type, $path, $quality));
    }

    /**
     * @param array<int, array{x: float, y: float, width: float, height: float}> $areas
     */
    private function blackOutWithImagick(string $sourcePath, array $areas, float $padding): \Imagick
    {
        $image = new \Imagick($sourcePath.'[0]');
        $image->autoOrient();
        $draw = new \ImagickDraw();
        $draw->setFillColor(new \ImagickPixel('black'));
        foreach ($this->pixelBoxes($areas, $padding, $image->getImageWidth(), $image->getImageHeight()) as [$x1, $y1, $x2, $y2]) {
            $draw->rectangle($x1, $y1, $x2, $y2);
        }
        $image->drawImage($draw);
        $image->stripImage();

        return $image;
    }

    /**
     * @param array<int, array{x: float, y: float, width: float, height: float}> $areas
     * @return array{0: \GdImage, 1: int} The image and its IMAGETYPE_ constant.
     */
    private function blackOutWithGd(string $sourcePath, array $areas, float $padding): array
    {
        [, , $type] = (array) getimagesize($sourcePath);
        $image = $this->orientGdImage($this->loadGdImage($sourcePath, (int) $type), $sourcePath, (int) $type);
        $black = (int) imagecolorallocate($image, 0, 0, 0);
        foreach ($this->pixelBoxes($areas, $padding, imagesx($image), imagesy($image)) as [$x1, $y1, $x2, $y2]) {
            imagefilledrectangle($image, $x1, $y1, $x2, $y2, $black);
        }

        return [$image, (int) $type];
    }

    /**
     * Run $write, then free the image whatever happens.
     *
     * @param \Imagick|\GdImage $image
     */
    private function finish($image, callable $write): void
    {
        try {
            $write();
        } finally {
            if ($image instanceof \Imagick) {
                $image->clear();
                $image->destroy();
            } else {
                imagedestroy($image);
            }
        }
    }

    /**
     * Each box in pixels, padded and kept inside the image.
     *
     * @param array<int, array{x: float, y: float, width: float, height: float}> $areas
     * @return list<array{0: int, 1: int, 2: int, 3: int}>
     */
    private function pixelBoxes(array $areas, float $padding, int $width, int $height): array
    {
        $boxes = [];
        foreach ($areas as $area) {
            $boxes[] = [
                max(0, (int) floor(($area['x'] - $padding) * $width)),
                max(0, (int) floor(($area['y'] - $padding) * $height)),
                min($width - 1, (int) ceil(($area['x'] + $area['width'] + $padding) * $width)),
                min($height - 1, (int) ceil(($area['y'] + $area['height'] + $padding) * $height)),
            ];
        }

        return $boxes;
    }
}
