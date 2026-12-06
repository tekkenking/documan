<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Metadata;

/**
 * Reads and rewrites an EXIF block (a TIFF structure) without changing its
 * length, so it can be edited inside a file whose other parts point at fixed
 * offsets.
 */
final class Exif
{
    private const ORIENTATION = 0x0112;

    private const GPS_POINTER = 0x8825;

    /** Bytes per value for each TIFF field type. */
    private const TYPE_SIZES = [1 => 1, 2 => 1, 3 => 2, 4 => 4, 5 => 8, 6 => 1, 7 => 1, 8 => 2, 9 => 4, 10 => 8, 11 => 4, 12 => 8];

    private function __construct(private string $tiff, private bool $littleEndian)
    {
    }

    /**
     * The orientation tag (1 to 8), or 1 when the block has none or can't be read.
     */
    public static function orientation(string $tiff): int
    {
        $exif = self::read($tiff);
        $entry = $exif?->entry($exif->firstIfd(), self::ORIENTATION);
        if ($entry === null) {
            return 1;
        }

        $value = $exif->u16($entry + 8);

        return $value >= 1 && $value <= 8 ? $value : 1;
    }

    /**
     * The block with its GPS section and the values it points to overwritten
     * with zeros, the same length as before. Null when it can't be read
     * safely, so the caller can remove more instead.
     */
    public static function withoutGps(string $tiff): ?string
    {
        $exif = self::read($tiff);
        if ($exif === null) {
            return null;
        }

        $pointer = $exif->entry($exif->firstIfd(), self::GPS_POINTER);
        if ($pointer === null) {
            return $tiff;
        }

        return $exif->clearIfd($exif->u32($pointer + 8)) ? $exif->tiff : null;
    }

    /**
     * A block of exactly $length bytes that holds only the orientation, or
     * nothing at all when the picture is already upright.
     */
    public static function orientationOnly(int $orientation, int $length): string
    {
        $entries = $orientation > 1 && $orientation <= 8
            ? pack('n', 1).pack('nnNnn', self::ORIENTATION, 3, 1, $orientation, 0)
            : pack('n', 0);
        $block = 'MM'.pack('nN', 42, 8).$entries.pack('N', 0);

        if (strlen($block) > $length) {
            return str_repeat("\0", $length);
        }

        return str_pad($block, $length, "\0");
    }

    private static function read(string $tiff): ?self
    {
        $order = substr($tiff, 0, 2);
        if (strlen($tiff) < 8 || ($order !== 'II' && $order !== 'MM')) {
            return null;
        }

        $exif = new self($tiff, $order === 'II');

        return $exif->u16(2) === 42 ? $exif : null;
    }

    private function firstIfd(): int
    {
        return $this->u32(4);
    }

    /**
     * The offset of the entry for $tag in the directory at $ifd, or null.
     */
    private function entry(int $ifd, int $tag): ?int
    {
        $count = $this->entryCount($ifd);
        for ($i = 0; $i < $count; $i++) {
            $entry = $ifd + 2 + $i * 12;
            if ($this->u16($entry) === $tag) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Zero every value the directory points to, then the directory itself.
     */
    private function clearIfd(int $ifd): bool
    {
        $count = $this->entryCount($ifd);
        if ($count < 0) {
            return false;
        }

        for ($i = 0; $i < $count; $i++) {
            if (!$this->clearValue($ifd + 2 + $i * 12)) {
                return false;
            }
        }

        $this->zero($ifd + 2, min($count * 12 + 4, strlen($this->tiff) - $ifd - 2));
        $this->tiff = substr_replace($this->tiff, $this->pack16(0), $ifd, 2);

        return true;
    }

    /**
     * Zero the bytes an entry's value is stored in when they sit outside the entry.
     */
    private function clearValue(int $entry): bool
    {
        $size = (self::TYPE_SIZES[$this->u16($entry + 2)] ?? 0) * $this->u32($entry + 4);
        if ($size <= 4) {
            return true;
        }

        $offset = $this->u32($entry + 8);
        if ($offset < 8 || $offset + $size > strlen($this->tiff)) {
            return false;
        }

        $this->zero($offset, $size);

        return true;
    }

    /**
     * The number of entries in the directory at $ifd, or -1 when it lies
     * outside the block.
     */
    private function entryCount(int $ifd): int
    {
        if ($ifd < 8 || $ifd + 2 > strlen($this->tiff)) {
            return -1;
        }

        $count = $this->u16($ifd);

        return $ifd + 2 + $count * 12 <= strlen($this->tiff) ? $count : -1;
    }

    private function zero(int $offset, int $length): void
    {
        if ($length > 0) {
            $this->tiff = substr_replace($this->tiff, str_repeat("\0", $length), $offset, $length);
        }
    }

    private function u16(int $offset): int
    {
        $bytes = substr($this->tiff, $offset, 2);

        return strlen($bytes) === 2 ? unpack($this->littleEndian ? 'v' : 'n', $bytes)[1] : 0;
    }

    private function u32(int $offset): int
    {
        $bytes = substr($this->tiff, $offset, 4);

        return strlen($bytes) === 4 ? unpack($this->littleEndian ? 'V' : 'N', $bytes)[1] : 0;
    }

    private function pack16(int $value): string
    {
        return pack($this->littleEndian ? 'v' : 'n', $value);
    }
}
