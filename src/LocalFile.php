<?php

declare(strict_types=1);

namespace Tekkenking\Documan;

use Illuminate\Http\UploadedFile;

/**
 * A file documan can read from the local disk, made from whatever the app
 * has: an uploaded file, a path, or an object with a stream() method, such
 * as a Spatie Media Library item, which is copied to a temporary file.
 */
final class LocalFile
{
    private function __construct(public readonly string $path, private readonly bool $temporary)
    {
    }

    public static function from(mixed $file): self
    {
        if ($file instanceof UploadedFile && !$file->isValid()) {
            throw new DocumanException('The upload failed, so there is no file to read.');
        }
        if ($file instanceof \SplFileInfo) {
            $file = $file->getRealPath();
        }
        if (is_string($file) && $file !== '' && is_file($file) && is_readable($file)) {
            return new self($file, false);
        }
        if (is_object($file) && method_exists($file, 'stream')) {
            return self::copy($file->stream());
        }

        throw new DocumanException('documan needs an uploaded file, a path to a readable file, or a Media Library item.');
    }

    /** Remove the copy, if one was made. The file it came from is never touched. */
    public function release(): void
    {
        if ($this->temporary) {
            @unlink($this->path);
        }
    }

    /**
     * Whether the file is a PDF, or an image no larger than maxImagePixels.
     */
    public function isCheckable(): bool
    {
        if (Ai\PdfForAi::isPdf($this->path)) {
            return true;
        }

        $size = @getimagesize($this->path);
        if ($size === false || $size[0] <= 0 || $size[1] <= 0) {
            return false;
        }
        $maxPixels = (int) config('documan.maxImagePixels', 40000000);

        return $maxPixels <= 0 || $size[0] <= intdiv($maxPixels, $size[1]);
    }

    public function isImage(): bool
    {
        return !Ai\PdfForAi::isPdf($this->path) && $this->isCheckable();
    }

    /**
     * The width and height of the image once turned upright, as a phone's
     * rotation note says, or null when it isn't an image.
     *
     * @return array{0: int, 1: int}|null
     */
    public function uprightSize(): ?array
    {
        $size = $this->isImage() ? @getimagesize($this->path) : false;
        if ($size === false) {
            return null;
        }
        $exif = function_exists('exif_read_data') && $size[2] === IMAGETYPE_JPEG ? @exif_read_data($this->path) : false;
        $turned = is_array($exif) && in_array((int) ($exif['Orientation'] ?? 1), [5, 6, 7, 8], true);

        return $turned ? [$size[1], $size[0]] : [$size[0], $size[1]];
    }

    /** The usual extension for the file's contents, such as 'jpg'. */
    public function extension(): string
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($this->path);
        $extension = \Symfony\Component\Mime\MimeTypes::getDefault()->getExtensions($mime)[0] ?? null;

        return $extension === 'jpeg' ? 'jpg' : (string) ($extension ?? pathinfo($this->path, PATHINFO_EXTENSION));
    }

    /**
     * @param mixed $stream
     */
    private static function copy($stream): self
    {
        if (!is_resource($stream)) {
            throw new DocumanException('The file could not be opened for reading.');
        }

        $path = tempnam(sys_get_temp_dir(), 'documan_read_');
        $target = $path === false ? false : fopen($path, 'wb');
        if ($path === false || $target === false) {
            throw new DocumanException('A temporary copy of the file could not be made.');
        }

        try {
            $copied = stream_copy_to_stream($stream, $target);
        } finally {
            fclose($target);
            fclose($stream);
        }
        if ($copied === false) {
            @unlink($path);

            throw new DocumanException('The file could not be copied for reading.');
        }

        return new self($path, true);
    }
}
