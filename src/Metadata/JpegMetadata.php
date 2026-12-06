<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Metadata;

/**
 * Removes hidden data from a JPEG without re-encoding it. Every edit keeps
 * the file's length, so the pixels and any images embedded after the main
 * one (as iPhones store) are untouched.
 */
final class JpegMetadata
{
    private const EXIF = "Exif\0\0";

    private const XMP = ["http://ns.adobe.com/xap/1.0/\0", "http://ns.adobe.com/xmp/extension/\0"];

    public static function strip(string $jpeg, string $mode): string
    {
        $jpeg = self::rewriteExif($jpeg, $mode);
        $jpeg = self::blankXmp($jpeg, $mode);

        return $mode === MetadataStripper::ALL ? self::blankHeaderSegments($jpeg) : $jpeg;
    }

    /**
     * Every EXIF block, in the main image and in any embedded one.
     */
    private static function rewriteExif(string $jpeg, string $mode): string
    {
        foreach (self::app1Segments($jpeg, [self::EXIF]) as [, $start, $end]) {
            $tiff = substr($jpeg, $start, $end - $start);
            $jpeg = substr_replace($jpeg, self::cleanTiff($tiff, $mode), $start, strlen($tiff));
        }

        return $jpeg;
    }

    /**
     * XMP can repeat the GPS position in text, so it goes in 'all' mode and
     * whenever it mentions GPS.
     */
    private static function blankXmp(string $jpeg, string $mode): string
    {
        foreach (self::app1Segments($jpeg, self::XMP) as [$segment, $start, $end]) {
            $xmp = substr($jpeg, $start, $end - $start);
            if ($mode === MetadataStripper::ALL || stripos($xmp, 'GPS') !== false) {
                $jpeg = self::toBlankComment($jpeg, $segment, $end);
            }
        }

        return $jpeg;
    }

    /**
     * IPTC (APP13) and comment segments in the main image's header.
     */
    private static function blankHeaderSegments(string $jpeg): string
    {
        foreach (self::headerSegments($jpeg) as [$marker, $segment, $end]) {
            if ($marker === "\xED" || $marker === "\xFE") {
                $jpeg = self::toBlankComment($jpeg, $segment, $end);
            }
        }

        return $jpeg;
    }

    /**
     * An EXIF block cleaned for $mode. When the GPS section can't be found
     * safely, everything but the orientation goes, rather than too little.
     */
    public static function cleanTiff(string $tiff, string $mode): string
    {
        if ($mode === MetadataStripper::LOCATION) {
            $withoutGps = Exif::withoutGps($tiff);
            if ($withoutGps !== null) {
                return $withoutGps;
            }
        }

        return Exif::orientationOnly(Exif::orientation($tiff), strlen($tiff));
    }

    /**
     * Every APP1 segment that starts with one of the signatures, anywhere
     * in the file.
     *
     * @param array<int, string> $signatures
     * @return array<int, array{0: int, 1: int, 2: int}> [segment start, content start after the signature, end]
     */
    private static function app1Segments(string $jpeg, array $signatures): array
    {
        $found = [];
        $offset = 0;
        while (($at = strpos($jpeg, "\xFF\xE1", $offset)) !== false) {
            $offset = $at + 2;
            $end = $at + 2 + self::length($jpeg, $at + 2);
            foreach ($signatures as $signature) {
                $start = $at + 4 + strlen($signature);
                if ($end <= strlen($jpeg) && $start <= $end && substr($jpeg, $at + 4, strlen($signature)) === $signature) {
                    $found[] = [$at, $start, $end];
                }
            }
        }

        return $found;
    }

    /**
     * The segments between the start of the file and its first scan.
     *
     * @return array<int, array{0: string, 1: int, 2: int}> [marker, segment start, end]
     */
    private static function headerSegments(string $jpeg): array
    {
        $segments = [];
        $offset = 2;
        while ($offset + 4 <= strlen($jpeg) && $jpeg[$offset] === "\xFF") {
            $marker = $jpeg[$offset + 1];
            if ($marker === "\xFF") {
                $offset++;

                continue;
            }
            if ($marker === "\xDA" || $marker === "\xD9") {
                break;
            }

            $end = $offset + 2 + self::length($jpeg, $offset + 2);
            if ($end > strlen($jpeg)) {
                break;
            }
            $segments[] = [$marker, $offset, $end];
            $offset = $end;
        }

        return $segments;
    }

    /**
     * Turn the segment starting at $segment into a comment of spaces, the
     * same length.
     */
    private static function toBlankComment(string $jpeg, int $segment, int $end): string
    {
        $jpeg = substr_replace($jpeg, "\xFE", $segment + 1, 1);

        return substr_replace($jpeg, str_repeat(' ', $end - $segment - 4), $segment + 4, $end - $segment - 4);
    }

    private static function length(string $jpeg, int $offset): int
    {
        $bytes = substr($jpeg, $offset, 2);

        return strlen($bytes) === 2 ? unpack('n', $bytes)[1] : 0;
    }
}
