<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Metadata;

/**
 * Removes hidden data from a WebP by rewriting its EXIF and XMP chunks in
 * place, so the container's sizes and flags stay valid.
 */
final class WebpMetadata
{
    public static function isWebp(string $bytes): bool
    {
        return str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP';
    }

    public static function strip(string $webp, string $mode): string
    {
        $offset = 12;
        while ($offset + 8 <= strlen($webp)) {
            $type = substr($webp, $offset, 4);
            $length = unpack('V', substr($webp, $offset + 4, 4))[1];
            if ($offset + 8 + $length > strlen($webp)) {
                break;
            }

            $data = substr($webp, $offset + 8, $length);
            $webp = substr_replace($webp, self::cleanChunk($type, $data, $mode), $offset + 8, $length);
            $offset += 8 + $length + ($length % 2);
        }

        return $webp;
    }

    /**
     * The chunk's data cleaned for $mode, always the same length.
     */
    private static function cleanChunk(string $type, string $data, string $mode): string
    {
        if ($type === 'EXIF') {
            //Some writers keep JPEG's "Exif\0\0" prefix in front of the TIFF block.
            $prefix = str_starts_with($data, "Exif\0\0") ? "Exif\0\0" : '';

            return $prefix.JpegMetadata::cleanTiff(substr($data, strlen($prefix)), $mode);
        }

        if ($type === 'XMP ') {
            return MetadataStripper::blankXmp($data, $mode);
        }

        return $data;
    }
}
