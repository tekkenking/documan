<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Metadata;

use Tekkenking\Documan\DocumanException;

/**
 * Removes hidden data from an AVIF by rewriting its Exif and XMP items in
 * place, so every box size and item location stays valid. The picture
 * itself is never touched.
 *
 * An AVIF lists its items in the 'meta' box: 'iinf' says what each item
 * is, and 'iloc' says where its bytes are. HEIC, the iPhone's format, is
 * laid out the same way, so it is cleaned the same way.
 */
final class AvifMetadata
{
    /** HEIF brands: AVIF, HEIC, and the generic still-image ones. */
    private const HEIF_BRANDS = ['avif', 'avis', 'heic', 'heix', 'heim', 'heis', 'hevc', 'hevx', 'mif1', 'msf1'];

    public static function isAvif(string $bytes): bool
    {
        return array_intersect(self::brands($bytes), ['avif', 'avis']) !== [];
    }

    /**
     * AVIF, HEIC, or another image in the HEIF layout.
     */
    public static function isHeif(string $bytes): bool
    {
        return array_intersect(self::brands($bytes), self::HEIF_BRANDS) !== [];
    }

    /**
     * The brands in the 'ftyp' box at the start, or none when there is none.
     *
     * @return list<string>
     */
    private static function brands(string $bytes): array
    {
        if (strlen($bytes) < 16 || substr($bytes, 4, 4) !== 'ftyp') {
            return [];
        }

        $size = min(strlen($bytes), (int) unpack('N', substr($bytes, 0, 4))[1]);
        $brands = str_split(substr($bytes, 8, max(0, $size - 8)), 4);
        unset($brands[1]); //The minor version, not a brand.

        return array_values($brands);
    }

    public static function strip(string $avif, string $mode): string
    {
        $meta = self::boxes($avif, 0, strlen($avif))['meta'] ?? throw self::unreadable();
        //'meta' starts with four bytes of version and flags.
        $children = self::boxes($avif, $meta[0] + 4, $meta[1]);
        $items = isset($children['iinf']) ? self::metadataItems($avif, $children['iinf']) : [];
        if ($items === []) {
            return $avif;
        }

        $locations = self::locations($avif, $children['iloc'] ?? throw self::unreadable(), $children['idat'][0] ?? null);
        foreach ($items as $id => $kind) {
            $parts = $locations[$id] ?? throw self::unreadable();
            $data = implode('', array_map(fn (array $part) => substr($avif, $part[0], $part[1]), $parts));
            $clean = $kind === 'exif' ? self::cleanExif($data, $mode) : MetadataStripper::blankXmp($data, $mode);
            foreach ($parts as [$offset, $length]) {
                $avif = substr_replace($avif, substr($clean, 0, $length), $offset, $length);
                $clean = substr($clean, $length);
            }
        }

        return $avif;
    }

    /**
     * The boxes between $from and $to, by type: [content start, end]. The
     * first of each type wins.
     *
     * @return array<string, array{0: int, 1: int}>
     */
    private static function boxes(string $bytes, int $from, int $to): array
    {
        $boxes = [];
        while ($from + 8 <= $to) {
            $size = self::number($bytes, $from, 4, $to);
            $type = substr($bytes, $from, 4);
            $start = $from + 4;
            if ($size === 1) {
                $size = self::number($bytes, $start, 8, $to);
            }
            $end = $size === 0 ? $to : $from - 4 + $size;
            if ($end > $to || $end < $start) {
                throw self::unreadable();
            }
            $boxes[$type] ??= [$start, $end];
            $from = $end;
        }

        return $boxes;
    }

    /**
     * The Exif and XMP items, by item id.
     *
     * @param array{0: int, 1: int} $iinf
     * @return array<int, 'exif'|'xmp'>
     */
    private static function metadataItems(string $bytes, array $iinf): array
    {
        [$at, $end] = $iinf;
        self::assertRoom($at, 4, $end);
        $countBytes = ord($bytes[$at]) === 0 ? 2 : 4;
        $at += 4 + $countBytes;

        $items = [];
        while ($at + 8 <= $end) {
            $size = self::number($bytes, $at, 4, $end);
            $infeEnd = $at - 4 + $size;
            if (substr($bytes, $at, 4) === 'infe' && $infeEnd <= $end && $size >= 8) {
                $kind = self::itemKind(substr($bytes, $at + 4, $size - 8));
                if ($kind !== null) {
                    $items[$kind[0]] = $kind[1];
                }
            }
            $at = max($infeEnd, $at + 4);
        }

        return $items;
    }

    /**
     * One 'infe' box's item id and kind, or null when it is neither Exif nor XMP.
     *
     * @return array{0: int, 1: 'exif'|'xmp'}|null
     */
    private static function itemKind(string $infe): ?array
    {
        $version = ord($infe[0] ?? "\0");
        if ($version < 2 || strlen($infe) < 12) {
            return null;
        }

        $idBytes = $version === 2 ? 2 : 4;
        $at = 4;
        $id = self::number($infe, $at, $idBytes, strlen($infe));
        $type = substr($infe, $at + 2, 4);
        //After the type: the item's name, then for 'mime' its content type.
        $fields = explode("\0", substr($infe, $at + 6));

        return match (true) {
            $type === 'Exif' => [$id, 'exif'],
            $type === 'mime' && ($fields[1] ?? '') === 'application/rdf+xml' => [$id, 'xmp'],
            default => null,
        };
    }

    /**
     * Where each item's bytes are in the file: id => list of [offset, length].
     *
     * @param array{0: int, 1: int} $iloc
     * @return array<int, list<array{0: int, 1: int}>>
     */
    private static function locations(string $bytes, array $iloc, ?int $idat): array
    {
        [$at, $end] = $iloc;
        self::assertRoom($at, 4, $end);
        $version = ord($bytes[$at]);
        $at += 4;
        $sizes = self::number($bytes, $at, 2, $end);
        [$offsetSize, $lengthSize, $baseSize] = [$sizes >> 12, ($sizes >> 8) & 15, ($sizes >> 4) & 15];
        $indexSize = $version > 0 ? $sizes & 15 : 0;
        $count = self::number($bytes, $at, $version < 2 ? 2 : 4, $end);

        $locations = [];
        for ($i = 0; $i < $count; $i++) {
            $id = self::number($bytes, $at, $version < 2 ? 2 : 4, $end);
            $method = $version > 0 ? self::number($bytes, $at, 2, $end) & 15 : 0;
            $at += 2; //Data reference index.
            $base = self::number($bytes, $at, $baseSize, $end);
            $extents = self::number($bytes, $at, 2, $end);
            for ($e = 0; $e < $extents; $e++) {
                $at += $indexSize;
                $offset = $base + self::number($bytes, $at, $offsetSize, $end);
                $length = self::number($bytes, $at, $lengthSize, $end);
                $locations[$id][] = self::place($bytes, $method, $idat, $offset, $length);
            }
        }

        return $locations;
    }

    /**
     * An extent as [offset, length] in the file, checked to lie inside it.
     *
     * @return array{0: int, 1: int}
     */
    private static function place(string $bytes, int $method, ?int $idat, int $offset, int $length): array
    {
        //0: the offset is in the file. 1: it is inside the 'idat' box.
        $offset += match (true) {
            $method === 0 => 0,
            $method === 1 && $idat !== null => $idat,
            default => throw self::unreadable(),
        };
        $length = $length === 0 ? strlen($bytes) - $offset : $length;
        if ($offset < 0 || $length < 0 || $offset + $length > strlen($bytes)) {
            throw self::unreadable();
        }

        return [$offset, $length];
    }

    /**
     * An Exif item starts with where its TIFF block begins, then the block.
     */
    private static function cleanExif(string $data, string $mode): string
    {
        $tiffStart = strlen($data) >= 4 ? 4 + (int) unpack('N', substr($data, 0, 4))[1] : PHP_INT_MAX;
        if ($tiffStart >= strlen($data)) {
            return str_repeat("\0", strlen($data));
        }

        return substr($data, 0, $tiffStart).JpegMetadata::cleanTiff(substr($data, $tiffStart), $mode);
    }

    /**
     * A big-endian number of $size bytes at $at, moving $at past it.
     */
    private static function number(string $bytes, int &$at, int $size, int $end): int
    {
        if ($size === 0) {
            return 0;
        }
        if (!in_array($size, [2, 4, 8], true) || $at + $size > $end) {
            throw self::unreadable();
        }

        $value = (int) unpack(['2' => 'n', '4' => 'N', '8' => 'J'][$size], substr($bytes, $at, $size))[1];
        $at += $size;

        return $value;
    }

    /**
     * Refuse a box too short to hold its own version and flags.
     */
    private static function assertRoom(int $at, int $bytes, int $end): void
    {
        if ($at + $bytes > $end) {
            throw self::unreadable();
        }
    }

    private static function unreadable(): DocumanException
    {
        return new DocumanException('documan could not find where this AVIF or HEIC keeps its hidden data, such as a GPS position, so it was not stored.');
    }
}
