<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Tekkenking\Documan\ImageResizer;

/**
 * Stores a copy of an image with areas blacked out, upright and with no
 * hidden data. Each box is padded, since a model's boxes can be a little
 * small. The original is left as it is.
 */
final class Redactor extends ImageResizer
{
    /**
     * @param array<int, array{x: float, y: float, width: float, height: float}> $areas Fractions of the upright image.
     * @param float $padding Added on every side, as a fraction of the image's width and height.
     */
    public function store(string $sourcePath, string $target, array $areas, float $padding = 0.02): void
    {
        if ($this->useImagick) {
            $this->storeWithImagick($sourcePath, $target, $areas, $padding);

            return;
        }

        [, , $type] = (array) getimagesize($sourcePath);
        $image = $this->orientGdImage($this->loadGdImage($sourcePath, (int) $type), $sourcePath, (int) $type);

        try {
            $black = (int) imagecolorallocate($image, 0, 0, 0);
            foreach ($this->pixelBoxes($areas, $padding, imagesx($image), imagesy($image)) as [$x1, $y1, $x2, $y2]) {
                imagefilledrectangle($image, $x1, $y1, $x2, $y2, $black);
            }
            $this->storeGdImage($image, (int) $type, $target);
        } finally {
            imagedestroy($image);
        }
    }

    /**
     * @param array<int, array{x: float, y: float, width: float, height: float}> $areas
     */
    private function storeWithImagick(string $sourcePath, string $target, array $areas, float $padding): void
    {
        $image = new \Imagick($sourcePath.'[0]');

        try {
            $image->autoOrient();
            $draw = new \ImagickDraw();
            $draw->setFillColor(new \ImagickPixel('black'));
            foreach ($this->pixelBoxes($areas, $padding, $image->getImageWidth(), $image->getImageHeight()) as [$x1, $y1, $x2, $y2]) {
                $draw->rectangle($x1, $y1, $x2, $y2);
            }
            $image->drawImage($draw);
            $image->stripImage();
            $this->storeImagickImage($image, $target);
        } finally {
            $image->clear();
            $image->destroy();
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
