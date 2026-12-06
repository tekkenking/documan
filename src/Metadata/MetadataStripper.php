<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Metadata;

use RuntimeException;
use Tekkenking\Documan\DocumanException;

/**
 * Removes hidden data, such as the GPS position a phone records, from an
 * image before documan stores it.
 *
 * The pixels are never re-encoded, so quality is unchanged, and the
 * orientation is kept so photos stay the right way up. When a GPS section
 * can't be read safely, more is removed rather than less.
 */
final class MetadataStripper
{
    /** Remove everything but the orientation. */
    public const ALL = 'all';

    /** Remove only the GPS position. */
    public const LOCATION = 'location';

    /** An empty XMP packet, padded with spaces to fill the old one. */
    private const EMPTY_XMP = '<?xpacket begin="" id="W5M0MpCehiHzreSzNTczkc9d"?><x:xmpmeta xmlns:x="adobe:ns:meta/"/><?xpacket end="w"?>';

    /**
     * The mode for a config or call value: 'all', 'location', or null to
     * keep everything.
     */
    public static function mode(mixed $value): ?string
    {
        return match (true) {
            $value === true, $value === self::ALL => self::ALL,
            $value === self::LOCATION => self::LOCATION,
            $value === false, $value === null, $value === 'none', $value === 'keep' => null,
            default => throw new DocumanException("documan's strip_metadata must be 'all', 'location' or false."),
        };
    }

    /**
     * Clean the image at $path. Returns the path to store from and whether
     * it is a temporary file the caller must delete. The file at $path is
     * never changed.
     *
     * @return array{0: string, 1: bool}
     */
    public function strip(string $path, ?string $mode): array
    {
        if ($mode === null) {
            return [$path, false];
        }

        $bytes = file_get_contents($path);
        if ($bytes === false) {
            throw new RuntimeException('Unable to read the image to remove its hidden data.');
        }

        $cleaned = self::clean($bytes, $mode);

        return $cleaned === $bytes ? [$path, false] : [$this->writeTemp($cleaned), true];
    }

    /**
     * The image's bytes cleaned for $mode. Formats without a known place for
     * hidden data, such as GIF, are returned as they are.
     */
    public static function clean(string $bytes, string $mode): string
    {
        return match (true) {
            str_starts_with($bytes, "\xFF\xD8\xFF") => JpegMetadata::strip($bytes, $mode),
            str_starts_with($bytes, PngMetadata::SIGNATURE) => PngMetadata::strip($bytes, $mode),
            WebpMetadata::isWebp($bytes) => WebpMetadata::strip($bytes, $mode),
            AvifMetadata::isAvif($bytes) => AvifMetadata::strip($bytes, $mode),
            default => $bytes,
        };
    }

    /**
     * An XMP packet cleaned for $mode, always the same length: emptied for
     * 'all', and for 'location' when it mentions a GPS position.
     */
    public static function blankXmp(string $xmp, string $mode): string
    {
        if ($mode !== self::ALL && stripos($xmp, 'GPS') === false) {
            return $xmp;
        }

        return strlen($xmp) >= strlen(self::EMPTY_XMP)
            ? str_pad(self::EMPTY_XMP, strlen($xmp))
            : str_repeat(' ', strlen($xmp));
    }

    private function writeTemp(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'documan_clean_');
        if ($path === false || file_put_contents($path, $bytes) !== strlen($bytes)) {
            if ($path !== false) {
                @unlink($path);
            }

            throw new RuntimeException('Unable to write the cleaned image to a temporary file.');
        }

        return $path;
    }
}
