<?php

declare(strict_types=1);

namespace Tekkenking\Documan;

use Tekkenking\Documan\Ai\ImageForAi;

/**
 * A short fingerprint of what an image looks like (a "difference hash"),
 * so a copy that was resized, re-saved or re-compressed can be spotted.
 * It needs no AI. A crop or a heavy edit gives a different fingerprint.
 */
final class Fingerprint
{
    /** How many of the 64 bits may differ for two images to count as the same. */
    public const TOLERANCE = 6;

    /**
     * Sixteen hex characters for the image at $path.
     */
    public static function of(string $path): string
    {
        //Upright, flattened onto white and small, so rotation flags and
        //transparency don't change the fingerprint.
        [$jpeg] = (new ImageForAi())->make($path, 256, 256);
        $small = imagecreatefromstring($jpeg);
        if ($small === false) {
            throw new DocumanException('The image could not be read to take its fingerprint.');
        }

        $grid = imagecreatetruecolor(9, 8);
        imagecopyresampled($grid, $small, 0, 0, 0, 0, 9, 8, imagesx($small), imagesy($small));
        imagedestroy($small);

        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $bits .= self::brightness($grid, $x, $y) < self::brightness($grid, $x + 1, $y) ? '1' : '0';
            }
        }
        imagedestroy($grid);

        return implode('', array_map(fn (string $nibble) => dechex((int) bindec($nibble)), str_split($bits, 4)));
    }

    /**
     * How many of the 64 bits differ: 0 is the same picture, around 32 is unrelated.
     */
    public static function distance(string $a, string $b): int
    {
        if (!self::valid($a) || !self::valid($b)) {
            throw new DocumanException('A fingerprint is 16 hex characters, as upload() returns it.');
        }

        $distance = 0;
        foreach (str_split($a) as $i => $nibble) {
            $distance += substr_count(decbin(hexdec($nibble) ^ hexdec($b[$i])), '1');
        }

        return $distance;
    }

    public static function similar(string $a, string $b, int $tolerance = self::TOLERANCE): bool
    {
        return self::distance($a, $b) <= $tolerance;
    }

    public static function valid(mixed $fingerprint): bool
    {
        return is_string($fingerprint) && preg_match('/^[0-9a-f]{16}$/', $fingerprint) === 1;
    }

    private static function brightness(\GdImage $image, int $x, int $y): float
    {
        $rgb = imagecolorat($image, $x, $y);

        return 0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF);
    }
}
