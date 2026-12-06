<?php

declare(strict_types=1);

namespace Tekkenking\Documan;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ImageResizer
{
    /** The extra copies of a resized image documan can save, and the setting that switches each on. */
    public const COPY_SETTINGS = ['webp' => 'outputWebp', 'avif' => 'outputAvif'];

    protected bool $useImagick;

    /** @var array{0: float, 1: float}|null Where to centre a crop, as fractions of the width and height. */
    protected ?array $crop = null;

    public function __construct(protected string $disk = 'public', protected string $visibility = 'public')
    {
        $this->useImagick = extension_loaded('imagick');
    }

    public function setDisk(string $disk): self
    {
        $this->disk = $disk;
        return $this;
    }

    public function setVisibility(string $visibility): self
    {
        $this->visibility = $visibility;
        return $this;
    }

    /**
     * Fill the whole box and cut off what doesn't fit, keeping the point
     * ($x, $y), given as fractions of the width and height, in view.
     * Without this, the image is shrunk to fit inside the box.
     */
    public function cropAround(float $x = 0.5, float $y = 0.5): self
    {
        $this->crop = [min(1.0, max(0.0, $x)), min(1.0, max(0.0, $y))];
        return $this;
    }

    /**
     * Resize an UploadedFile and store the result on the configured disk.
     */
    public function resizeAndPreserveExif(
        UploadedFile|string $file,
        string $fileNameWithPath,
        int $width = 800,
        ?int $height = null,
        string $watermarkPath = ''
    ): string|false {
        if ($file instanceof UploadedFile) {
            $realPath = $file->getRealPath();
            if ($realPath === false) {
                throw new \RuntimeException('Could not determine the real path of the uploaded file.');
            }
            $sourcePath = $realPath;
        } else {
            $sourcePath = $file;
        }

        return $this->resizeFromPath($sourcePath, $fileNameWithPath, $width, $height, $watermarkPath);
    }

    /**
     * Resize a file that is already stored on the configured disk.
     *
     * The source file is streamed to a local temp location, resized, and the
     * result is written back to the same disk as $targetFileName.
     */
    public function resizeFromStoredFile(
        string $sourceFileName,
        string $targetFileName,
        int $width = 800,
        ?int $height = null,
        string $watermarkPath = ''
    ): string|false {
        $tmpPath = $this->downloadStoredFileToTempPath($sourceFileName);

        try {
            return $this->resizeFromPath($tmpPath, $targetFileName, $width, $height, $watermarkPath);
        } finally {
            @unlink($tmpPath);
        }
    }

    /**
     * Core resize pipeline — operates on a local filesystem path.
     */
    protected function resizeFromPath(
        string $srcPath,
        string $fileNameWithPath,
        int $width,
        ?int $height,
        string $watermarkPath
    ): string|false {
        $this->validateResizeDimensions($srcPath, $width, $height);
        $this->assertCanRead($srcPath);

        try {
            if ($this->useImagick) {
                return $this->processWithImagick($srcPath, $fileNameWithPath, $width, $height, $watermarkPath);
            }

            return $this->processWithGD($srcPath, $fileNameWithPath, $width, $height, $watermarkPath);
        } catch (\Exception $e) {
            logger()->error('Image processing failed: ' . $e->getMessage());
            throw $e;
        }
    }

    protected function processWithImagick(string $srcPath, string $fileNameWithPath, int $width, ?int $height, string $watermarkPath): string
    {
        $imagick = new \Imagick($srcPath);

        try {
            if (!$imagick->valid()) {
                throw new \Exception('Invalid image file');
            }

            //Turned upright first, so the size is worked out on the picture
            //as it will be seen.
            $imagick->autoOrient();

            if (!$imagick->getImageWidth() || !$imagick->getImageHeight()) {
                throw new \Exception('Invalid image dimensions');
            }

            $this->shrinkImagick($imagick, $width, $height);

            if ($watermarkPath && file_exists($watermarkPath)) {
                $this->addWatermarkImagick($imagick, $watermarkPath);
            }

            $this->storeImagickImage($imagick, $fileNameWithPath);

            return $fileNameWithPath;
        } finally {
            $imagick->clear();
            $imagick->destroy();
        }
    }

    /**
     * Write the resized image, and its WebP and AVIF copies when those are switched on.
     */
    protected function storeImagickImage(\Imagick $imagick, string $fileNameWithPath): void
    {
        $quality = (int) config('documan.imageQuality', 90);
        //An AVIF upload is stored as AVIF, at AVIF's own quality.
        $ownQuality = self::copyQuality(strtolower(pathinfo($fileNameWithPath, PATHINFO_EXTENSION)), $quality);
        $imagick->setImageCompressionQuality($ownQuality);
        $imagick->setCompressionQuality($ownQuality);
        $primaryTmp = $this->createImageTempFile($fileNameWithPath);

        try {
            $imagick->writeImage($primaryTmp);
            $this->putTempFile($primaryTmp, $fileNameWithPath);
        } finally {
            @unlink($primaryTmp);
        }

        foreach (self::copiesSwitchedOn($fileNameWithPath) as $format => $copyPath) {
            if (!self::engineWrites($format, true)) {
                $this->warnCannotWrite($format, 'Imagick');
                continue;
            }

            $copy = clone $imagick;
            $copyTmp = $this->createImageTempFile($copyPath);

            try {
                $copy->setImageFormat($format);
                //AVIF reads the quality from the wand, not the image; set both.
                $copy->setImageCompressionQuality(self::copyQuality($format, $quality));
                $copy->setCompressionQuality(self::copyQuality($format, $quality));
                $copy->writeImage($copyTmp);
                $this->putTempFile($copyTmp, $copyPath);
            } finally {
                @unlink($copyTmp);
                $copy->clear();
                $copy->destroy();
            }
        }
    }

    /**
     * The extra copies switched on for a resized image: format => its name.
     * A copy in the image's own format is skipped.
     *
     * @return array<string, string>
     */
    public static function copiesSwitchedOn(string $fileName, ?array $config = null): array
    {
        $copies = [];
        foreach (self::COPY_SETTINGS as $format => $setting) {
            $on = $config !== null ? ($config[$setting] ?? false) : config('documan.'.$setting, false);
            $copyName = self::copyName($fileName, $format);
            if ($on && $copyName !== $fileName) {
                $copies[$format] = $copyName;
            }
        }

        return $copies;
    }

    /**
     * Every extra copy a resized image may have, switched on or not.
     *
     * @return list<string>
     */
    public static function possibleCopies(string $fileName): array
    {
        return array_map(fn (string $format) => self::copyName($fileName, $format), array_keys(self::COPY_SETTINGS));
    }

    /**
     * The name of a size's copy in $format: medium_a.jpg becomes medium_a.avif.
     */
    public static function copyName(string $fileName, string $format): string
    {
        return preg_replace('/\.\w+$/', '.'.$format, $fileName) ?? $fileName;
    }

    /**
     * AVIF has its own quality: at the JPEG number it comes out as big as the JPEG.
     */
    private static function copyQuality(string $format, int $quality): int
    {
        return $format === 'avif' ? (int) config('documan.avifQuality', 70) : $quality;
    }

    /**
     * Refuse an AVIF this server's image engine can't open, with a reason
     * a developer can act on, instead of the engine's own error.
     */
    protected function assertCanRead(string $path): void
    {
        $info = @getimagesize($path);
        if ($info === false || $info[2] !== IMAGETYPE_AVIF) {
            return;
        }

        if (!self::engineReads('avif', $this->useImagick)) {
            throw self::cannotRead('avif', $this->useImagick);
        }
    }

    /**
     * Whether the image engine can open a format: 'avif' or 'heic'. The
     * engine is Imagick when it is installed, else GD.
     */
    public static function engineReads(string $format, ?bool $imagick = null): bool
    {
        if ($imagick ?? extension_loaded('imagick')) {
            return \Imagick::queryFormats(strtoupper($format)) !== [];
        }

        //GD has never read HEIC.
        return $format === 'avif' && function_exists('imagecreatefromavif');
    }

    /**
     * Whether the image engine can write a format: 'jpg', 'png', 'webp' or 'avif'.
     */
    public static function engineWrites(string $format, ?bool $imagick = null): bool
    {
        if ($imagick ?? extension_loaded('imagick')) {
            return \Imagick::queryFormats($format === 'jpg' ? 'JPEG' : strtoupper($format)) !== [];
        }

        return match ($format) {
            'jpg' => function_exists('imagejpeg'),
            'png' => function_exists('imagepng'),
            'webp' => function_exists('imagewebp'),
            'avif' => function_exists('imageavif') && (imagetypes() & IMG_AVIF) !== 0,
            default => false,
        };
    }

    /**
     * The image at $path in another format, at a temporary path the caller
     * deletes: 'jpg', 'png', 'webp' or 'avif'. Turned upright; a GIF keeps
     * its first frame, and JPEG turns transparent areas white. Its hidden
     * data may be kept, to be removed like any other image's.
     */
    public function convert(string $path, string $format): string
    {
        $this->assertPixelsWithin($path);
        $this->assertCanRead($path);
        if (!self::engineWrites($format, $this->useImagick)) {
            $engine = $this->useImagick ? 'Imagick' : 'GD';
            throw new DocumanException("{$engine} on this server cannot write ".strtoupper($format).' images, so the upload could not be stored as '.$format.'.');
        }

        $target = $this->createImageTempFile('converted.'.$format);
        try {
            $this->useImagick
                ? $this->convertWithImagick($path, $format, $target)
                : $this->convertWithGd($path, $format, $target);
        } catch (\Throwable $e) {
            @unlink($target);
            throw $e;
        }

        return $target;
    }

    /**
     * Refuse an image too large to decode safely, judged from its header
     * alone. A HEIC, which getimagesize() can't read, is sized by Imagick.
     */
    protected function assertPixelsWithin(string $path): void
    {
        $info = @getimagesize($path);
        if ($info === false && !($this->useImagick && self::engineReads('heic', true))) {
            throw self::cannotRead('heic', $this->useImagick);
        }

        if ($info === false) {
            $probe = new \Imagick();
            $probe->pingImage($path.'[0]');
            $info = [$probe->getImageWidth(), $probe->getImageHeight()];
            $probe->destroy();
        }

        $pixels = $info[0] * $info[1];
        $maxPixels = (int) config('documan.maxImagePixels', 40000000);
        if ($pixels <= 0) {
            throw new DocumanException('Invalid image file or dimensions.');
        }
        if ($maxPixels > 0 && $pixels > $maxPixels) {
            throw new DocumanException('Source image exceeds the configured maximum pixel count.');
        }
    }

    private function convertWithImagick(string $path, string $format, string $target): void
    {
        //[0] is the main picture: the first frame of a GIF, the main image of a HEIC.
        $image = new \Imagick($path.'[0]');

        try {
            $image->autoOrient();
            if ($format === 'jpg' && $image->getImageAlphaChannel()) {
                $image->setImageBackgroundColor('white');
                $flat = $image->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
                $image->clear();
                $image = $flat;
            }
            $quality = self::copyQuality($format, (int) config('documan.imageQuality', 90));
            $image->setImageFormat($format === 'jpg' ? 'jpeg' : $format);
            //AVIF reads the quality from the wand, not the image; set both.
            $image->setImageCompressionQuality($quality);
            $image->setCompressionQuality($quality);
            $image->writeImage($target);
        } finally {
            $image->clear();
            $image->destroy();
        }
    }

    private function convertWithGd(string $path, string $format, string $target): void
    {
        [, , $type] = (array) getimagesize($path);
        $image = $this->orientGdImage($this->loadGdImage($path, (int) $type), $path, (int) $type);

        if ($format === 'jpg') {
            $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
            imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 255, 255, 255));
            imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
            imagedestroy($image);
            $image = $flat;
        } else {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        $types = ['jpg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG, 'webp' => IMAGETYPE_WEBP, 'avif' => IMAGETYPE_AVIF];
        try {
            $this->writeGdImageToPath($image, $types[$format], $target, (int) config('documan.imageQuality', 90));
        } finally {
            imagedestroy($image);
        }
    }

    private static function cannotRead(string $format, bool $imagick): DocumanException
    {
        $engine = $imagick ? 'Imagick' : 'GD';
        $name = strtoupper($format);
        $need = $format === 'heic' ? 'Imagick with HEIC support' : 'an image engine with AVIF support';

        return new DocumanException("{$engine} on this server cannot read {$name} images. Install {$need}, or remove '{$format}' from allowedFileExtensions in config/documan.php.");
    }

    private function warnCannotWrite(string $format, string $engine): void
    {
        logger()->warning("Documan: {$engine} on this server cannot write ".strtoupper($format).', so no .'.$format.' copy was made.');
    }

    protected function addWatermarkImagick(\Imagick $imagick, string $watermarkPath): void
    {
        $watermark = new \Imagick($watermarkPath);
        $watermark->evaluateImage(\Imagick::EVALUATE_MULTIPLY, 0.5, \Imagick::CHANNEL_ALPHA);

        $imagick->compositeImage(
            $watermark,
            \Imagick::COMPOSITE_OVER,
            $imagick->getImageWidth() - $watermark->getImageWidth() - 20,
            $imagick->getImageHeight() - $watermark->getImageHeight() - 20
        );
    }

    protected function processWithGD(string $srcPath, string $fileNameWithPath, int $width, ?int $height, string $watermarkPath): string
    {
        [$originalWidth, $originalHeight, $type] = getimagesize($srcPath);

        if (!$originalWidth || !$originalHeight) {
            throw new \Exception('Invalid image dimensions.');
        }

        $srcImage = $this->orientGdImage($this->loadGdImage($srcPath, $type), $srcPath, $type);
        [$targetWidth, $targetHeight, $fromX, $fromY, $fromWidth, $fromHeight] = $this->gdPlan(imagesx($srcImage), imagesy($srcImage), $width, $height);
        $dstImage = imagecreatetruecolor($targetWidth, $targetHeight);

        try {
            if (in_array($type, [IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF, IMAGETYPE_AVIF], true)) {
                imagealphablending($dstImage, false);
                imagesavealpha($dstImage, true);
                imagefill($dstImage, 0, 0, imagecolorallocatealpha($dstImage, 0, 0, 0, 127));
            }

            imagecopyresampled($dstImage, $srcImage, 0, 0, $fromX, $fromY, $targetWidth, $targetHeight, $fromWidth, $fromHeight);

            if ($watermarkPath && file_exists($watermarkPath)) {
                $this->addWatermarkGd($dstImage, $watermarkPath);
            }

            $this->storeGdImage($dstImage, $type, $fileNameWithPath);

            return $fileNameWithPath;
        } finally {
            imagedestroy($srcImage);
            imagedestroy($dstImage);
        }
    }

    protected function shrinkImagick(\Imagick $imagick, int $width, ?int $height): void
    {
        $sourceWidth = $imagick->getImageWidth();
        $sourceHeight = $imagick->getImageHeight();
        if ($this->crop === null || $height === null) {
            [$targetWidth, $targetHeight] = $this->fitWithin($sourceWidth, $sourceHeight, $width, $height);
            $imagick->resizeImage($targetWidth, $targetHeight, \Imagick::FILTER_LANCZOS, 1);

            return;
        }

        [$scaledWidth, $scaledHeight, $x, $y, $cropWidth, $cropHeight] = $this->cropWindow($sourceWidth, $sourceHeight, $width, $height);
        $imagick->resizeImage($scaledWidth, $scaledHeight, \Imagick::FILTER_LANCZOS, 1);
        $imagick->cropImage($cropWidth, $cropHeight, $x, $y);
        $imagick->setImagePage(0, 0, 0, 0);
    }

    /**
     * For GD: the output size, and the part of the source it is drawn from.
     *
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int}
     */
    protected function gdPlan(int $sourceWidth, int $sourceHeight, int $width, ?int $height): array
    {
        if ($this->crop === null || $height === null) {
            [$targetWidth, $targetHeight] = $this->fitWithin($sourceWidth, $sourceHeight, $width, $height);

            return [$targetWidth, $targetHeight, 0, 0, $sourceWidth, $sourceHeight];
        }

        [$scaledWidth, , $x, $y, $cropWidth, $cropHeight] = $this->cropWindow($sourceWidth, $sourceHeight, $width, $height);
        $back = $sourceWidth / $scaledWidth;

        return [
            $cropWidth, $cropHeight,
            (int) round($x * $back), (int) round($y * $back),
            max(1, (int) round($cropWidth * $back)), max(1, (int) round($cropHeight * $back)),
        ];
    }

    /**
     * Scale the image down until it covers the box, never enlarging it,
     * then cut a window of the box's shape centred on the crop point,
     * moved back inside the picture where it would run off an edge.
     *
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int} Scaled width and height, then the window's x, y, width and height.
     */
    protected function cropWindow(int $sourceWidth, int $sourceHeight, int $width, int $height): array
    {
        $scale = min(1, max($width / $sourceWidth, $height / $sourceHeight));
        $scaledWidth = max(1, (int) round($sourceWidth * $scale));
        $scaledHeight = max(1, (int) round($sourceHeight * $scale));

        $aspect = $width / $height;
        $cropWidth = max(1, (int) floor(min($width, $scaledWidth, $scaledHeight * $aspect)));
        $cropHeight = max(1, min($scaledHeight, (int) round($cropWidth / $aspect)));

        [$focusX, $focusY] = $this->crop ?? [0.5, 0.5];
        $x = (int) round(min(max($focusX * $scaledWidth - $cropWidth / 2, 0), $scaledWidth - $cropWidth));
        $y = (int) round(min(max($focusY * $scaledHeight - $cropHeight / 2, 0), $scaledHeight - $cropHeight));

        return [$scaledWidth, $scaledHeight, $x, $y, $cropWidth, $cropHeight];
    }

    /**
     * The largest size that fits inside the requested box without changing
     * the picture's shape and without enlarging it.
     *
     * The box used to be applied as given, so a 1600x900 photo asked for at
     * 800x800 came out squashed to a square. Imagick's bestfit already
     * behaved this way; the two engines now agree.
     *
     * @return array{0: int, 1: int}
     */
    protected function fitWithin(int $sourceWidth, int $sourceHeight, int $width, ?int $height): array
    {
        $scale = min(1, $width / $sourceWidth);

        if ($height !== null) {
            $scale = min($scale, $height / $sourceHeight);
        }

        return [
            max(1, (int) round($sourceWidth * $scale)),
            max(1, (int) round($sourceHeight * $scale)),
        ];
    }

    /**
     * @return \GdImage
     */
    protected function loadGdImage(string $srcPath, int $type)
    {
        $image = match ($type) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($srcPath),
            IMAGETYPE_PNG  => imagecreatefrompng($srcPath),
            IMAGETYPE_GIF  => imagecreatefromgif($srcPath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp')
                ? imagecreatefromwebp($srcPath)
                : throw new \Exception('WebP images are not supported by this GD installation.'),
            IMAGETYPE_AVIF => function_exists('imagecreatefromavif')
                ? imagecreatefromavif($srcPath)
                : throw self::cannotRead('avif', false),
            default        => throw new \Exception('Unsupported image type.')
        };

        if ($image === false) {
            throw new \Exception('The image could not be read.');
        }

        return $image;
    }

    /**
     * Turn a photo the way its EXIF data says it was taken.
     *
     * A phone stores a portrait photo as a landscape image plus a note to
     * rotate it. GD ignores the note, so without this a resized portrait
     * comes out on its side. Imagick is handled by autoOrient().
     *
     * @param \GdImage $image
     * @return \GdImage
     */
    protected function orientGdImage($image, string $srcPath, int $type)
    {
        if ($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($srcPath);
        $degrees = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };

        if ($degrees === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $degrees, 0);

        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    /**
     * @param \GdImage $dstImage
     */
    protected function addWatermarkGd($dstImage, string $watermarkPath): void
    {
        $watermark = @imagecreatefrompng($watermarkPath);

        if ($watermark === false) {
            throw new DocumanException('Failed to load watermark PNG image: ' . $watermarkPath);
        }

        try {
            $wmWidth = imagesx($watermark);
            $wmHeight = imagesy($watermark);
            imagecopy($dstImage, $watermark, imagesx($dstImage) - $wmWidth - 20, imagesy($dstImage) - $wmHeight - 20, 0, 0, $wmWidth, $wmHeight);
        } finally {
            imagedestroy($watermark);
        }
    }

    /**
     * Write the resized image, and its WebP and AVIF copies when those are switched on.
     *
     * @param \GdImage $dstImage
     */
    protected function storeGdImage($dstImage, int $type, string $fileNameWithPath): void
    {
        $quality = (int) config('documan.imageQuality', 90);
        $primaryTmp = $this->createImageTempFile($fileNameWithPath);

        try {
            $this->writeGdImageToPath($dstImage, $type, $primaryTmp, $quality);
            $this->putTempFile($primaryTmp, $fileNameWithPath);
        } finally {
            @unlink($primaryTmp);
        }

        foreach (self::copiesSwitchedOn($fileNameWithPath) as $format => $copyPath) {
            if (!self::engineWrites($format, false)) {
                //GD built without WebP has always skipped quietly; AVIF is often missing, so say so.
                if ($format !== 'webp') {
                    $this->warnCannotWrite($format, 'GD');
                }
                continue;
            }

            $copyTmp = $this->createImageTempFile($copyPath);

            try {
                $format === 'webp'
                    ? imagewebp($dstImage, $copyTmp, 85)
                    : imageavif($dstImage, $copyTmp, self::copyQuality($format, $quality));
                $this->putTempFile($copyTmp, $copyPath);
            } finally {
                @unlink($copyTmp);
            }
        }
    }

    protected function downloadStoredFileToTempPath(string $sourceFileName): string
    {
        $stream = Storage::disk($this->disk)->readStream($sourceFileName);

        if (!is_resource($stream)) {
            throw new \Exception('Unable to read source image from disk.');
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'documan_');
        if ($tmpPath === false) {
            fclose($stream);
            throw new \Exception('Unable to create local temp file for image processing.');
        }
        $tmpHandle = fopen($tmpPath, 'wb');

        if ($tmpHandle === false) {
            fclose($stream);

            @unlink($tmpPath);
            throw new \Exception('Unable to create local temp file for image processing.');
        }

        try {
            if (stream_copy_to_stream($stream, $tmpHandle) === false) {
                throw new \Exception('Unable to copy source image to a local temp file.');
            }
        } finally {
            fclose($tmpHandle);
            fclose($stream);
        }

        return $tmpPath;
    }

    protected function createImageTempFile(string $fileNameWithPath): string
    {
        $extension = pathinfo($fileNameWithPath, PATHINFO_EXTENSION);
        $tmpPath = tempnam(sys_get_temp_dir(), 'documan_');

        if ($extension === '') {
            return $tmpPath;
        }

        $renamedPath = $tmpPath . '.' . $extension;
        if (!rename($tmpPath, $renamedPath)) {
            @unlink($tmpPath);
            throw new \RuntimeException('Unable to create image output temp file.');
        }

        return $renamedPath;
    }

    protected function validateResizeDimensions(string $sourcePath, int $width, ?int $height): void
    {
        if ($width <= 0 || ($height !== null && $height <= 0)) {
            throw new \InvalidArgumentException('Image resize dimensions must be positive.');
        }

        $dimensions = @getimagesize($sourcePath);
        if ($dimensions === false || $dimensions[0] <= 0 || $dimensions[1] <= 0) {
            throw new \Exception('Invalid image file or dimensions.');
        }

        $maxPixels = (int) config('documan.maxImagePixels', 40000000);
        if ($maxPixels <= 0) {
            return;
        }

        [$sourceWidth, $sourceHeight] = $dimensions;
        if ($sourceWidth > intdiv($maxPixels, $sourceHeight)) {
            throw new \Exception('Source image exceeds the configured maximum pixel count.');
        }

        [$targetWidth, $targetHeight] = $this->fitWithin($sourceWidth, $sourceHeight, $width, $height);
        if ($targetWidth > intdiv($maxPixels, $targetHeight)) {
            throw new \Exception('Resized image exceeds the configured maximum pixel count.');
        }
    }

    private function putTempFile(string $path, string $targetFileName): void
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new \RuntimeException('Unable to open the processed image file.');
        }

        try {
            Storage::disk($this->disk)->put(
                $targetFileName,
                $stream,
                ['visibility' => $this->visibility]
            );
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param mixed $image GD image resource (\GdImage when ext-gd is installed)
     */
    protected function writeGdImageToPath($image, int $type, string $path, int $quality): void
    {
        match ($type) {
            IMAGETYPE_PNG => imagepng($image, $path, (int) round((100 - $quality) / 10)),
            IMAGETYPE_GIF => imagegif($image, $path),
            IMAGETYPE_WEBP => imagewebp($image, $path, $quality),
            IMAGETYPE_AVIF => imageavif($image, $path, self::copyQuality('avif', $quality)),
            default       => imagejpeg($image, $path, $quality),
        };
    }

}
