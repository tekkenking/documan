<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\ImageResizer;

/**
 * The copy of an image that is sent to an AI model: turned upright, made
 * no bigger than it needs to be, and saved as a JPEG with no hidden data,
 * so the model never receives a GPS position and costs stay low.
 */
final class ImageForAi extends ImageResizer
{
    /**
     * @return array{0: string, 1: string} [bytes, media type]
     */
    public function make(string $path, int $maxWidth, int $maxHeight): array
    {
        $this->assertCanRead($path);

        $bytes = $this->useImagick
            ? $this->withImagick($path, $maxWidth, $maxHeight)
            : $this->withGd($path, $maxWidth, $maxHeight);

        return [$bytes, 'image/jpeg'];
    }

    private function withImagick(string $path, int $maxWidth, int $maxHeight): string
    {
        //[0] reads only the first frame of an animated image.
        $image = new \Imagick($path.'[0]');

        try {
            $image->autoOrient();
            [$width, $height] = $this->fitWithin($image->getImageWidth(), $image->getImageHeight(), $maxWidth, $maxHeight);
            $image->resizeImage($width, $height, \Imagick::FILTER_LANCZOS, 1);
            $image->setImageBackgroundColor('white');
            $flat = $image->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
            $flat->stripImage();
            $flat->setImageFormat('jpeg');
            $flat->setImageCompressionQuality(85);
            $bytes = $flat->getImageBlob();
            $flat->destroy();

            return $bytes;
        } finally {
            $image->destroy();
        }
    }

    private function withGd(string $path, int $maxWidth, int $maxHeight): string
    {
        $info = @getimagesize($path);
        if ($info === false) {
            throw new DocumanException('The image could not be read to send to the AI.');
        }

        $source = $this->orientGdImage($this->loadGdImage($path, $info[2]), $path, $info[2]);
        [$width, $height] = $this->fitWithin(imagesx($source), imagesy($source), $maxWidth, $maxHeight);
        $copy = imagecreatetruecolor($width, $height);
        imagefill($copy, 0, 0, (int) imagecolorallocate($copy, 255, 255, 255));
        imagecopyresampled($copy, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        ob_start();
        imagejpeg($copy, null, 85);

        return (string) ob_get_clean();
    }
}
