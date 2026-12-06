<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Tests\Support;

/**
 * Builds small images that carry the hidden data a phone records: the
 * camera make, the orientation, and a GPS position.
 */
final class PhotoWithHiddenData
{
    /** The latitude's seconds, 12.34, as a rational: a byte pattern easy to look for. */
    public const SECONDS = 1234;

    public static function tiff(bool $littleEndian = false, int $orientation = 6): string
    {
        $p16 = fn (int $v) => pack($littleEndian ? 'v' : 'n', $v);
        $p32 = fn (int $v) => pack($littleEndian ? 'V' : 'N', $v);
        $entry = fn (int $tag, int $type, int $count, string $value) => $p16($tag).$p16($type).$p32($count).$value;

        //IFD0 at 8: Make, Orientation, GPS pointer. Make's text follows at 50.
        $ifd0 = $p16(3)
            .$entry(0x010F, 2, 6, $p32(50))
            .$entry(0x0112, 3, 1, $p16($orientation).$p16(0))
            .$entry(0x8825, 4, 1, $p32(56))
            .$p32(0);

        //The GPS directory at 56, with its two coordinates at 110 and 134.
        $gps = $p16(4)
            .$entry(1, 2, 2, "N\0\0\0")
            .$entry(2, 5, 3, $p32(110))
            .$entry(3, 2, 2, "E\0\0\0")
            .$entry(4, 5, 3, $p32(134))
            .$p32(0);

        $rational = fn (int $n, int $d) => $p32($n).$p32($d);
        $latitude = $rational(6, 1).$rational(27, 1).$rational(self::SECONDS, 100);
        $longitude = $rational(3, 1).$rational(23, 1).$rational(456, 100);

        return ($littleEndian ? 'II' : 'MM').$p16(42).$p32(8).$ifd0."Canon\0".$gps.$latitude.$longitude;
    }

    /**
     * A JPEG with an EXIF segment and, optionally, an XMP segment that
     * repeats the GPS position.
     */
    public static function jpeg(bool $littleEndian = false, int $orientation = 6, bool $withXmp = false): string
    {
        $image = imagecreatetruecolor(64, 32);
        imagefilledrectangle($image, 0, 0, 31, 31, imagecolorallocate($image, 200, 40, 40));
        ob_start();
        imagejpeg($image, null, 90);
        $plain = (string) ob_get_clean();

        $segments = self::app1("Exif\0\0".self::tiff($littleEndian, $orientation));
        if ($withXmp) {
            $segments .= self::app1("http://ns.adobe.com/xap/1.0/\0".'<x:xmpmeta><rdf:Description exif:GPSLatitude="6,27.2N"/></x:xmpmeta>');
        }

        return substr($plain, 0, 2).$segments.substr($plain, 2);
    }

    public static function app1(string $content): string
    {
        return "\xFF\xE1".pack('n', strlen($content) + 2).$content;
    }

    public static function write(string $bytes, string $extension = 'jpg'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'documan_test_').'.'.$extension;
        file_put_contents($path, $bytes);

        return $path;
    }
}
