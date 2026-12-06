<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Metadata;

/**
 * Removes hidden data from a PNG by dropping or rewriting its metadata
 * chunks. The image data chunks are copied as they are.
 */
final class PngMetadata
{
    public const SIGNATURE = "\x89PNG\r\n\x1a\n";

    /** Text chunks whose keyword marks them as copies of EXIF or XMP. */
    private const EMBEDDED = ['XML:com.adobe.xmp', 'Raw profile type exif', 'Raw profile type APP1', 'Raw profile type xmp'];

    public static function strip(string $png, string $mode): string
    {
        $out = self::SIGNATURE;
        $offset = strlen(self::SIGNATURE);

        while ($offset + 12 <= strlen($png)) {
            $length = unpack('N', substr($png, $offset, 4))[1];
            $type = substr($png, $offset + 4, 4);
            $data = substr($png, $offset + 8, $length);
            if (strlen($data) !== $length) {
                return $png;
            }

            $out .= self::cleanChunk($type, $data, $mode) ?? '';
            $offset += 12 + $length;
        }

        return $out.substr($png, $offset);
    }

    /**
     * The chunk to write in place of this one, or null to leave it out.
     */
    private static function cleanChunk(string $type, string $data, string $mode): ?string
    {
        if ($type === 'eXIf') {
            $tiff = JpegMetadata::cleanTiff($data, $mode);

            return Exif::orientation($tiff) > 1 || $mode === MetadataStripper::LOCATION ? self::chunk($type, $tiff) : null;
        }

        if (in_array($type, ['tEXt', 'zTXt', 'iTXt'], true) && self::dropText($data, $mode)) {
            return null;
        }

        return self::chunk($type, $data);
    }

    /**
     * 'all' drops every text chunk; 'location' drops only the ones that
     * carry EXIF or XMP, which may hold a GPS position.
     */
    private static function dropText(string $data, string $mode): bool
    {
        if ($mode === MetadataStripper::ALL) {
            return true;
        }

        $keyword = strstr($data, "\0", true);

        return $keyword !== false && in_array($keyword, self::EMBEDDED, true);
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }
}
