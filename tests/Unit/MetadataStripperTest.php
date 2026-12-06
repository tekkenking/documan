<?php

declare(strict_types=1);

use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\Metadata\Exif;
use Tekkenking\Documan\Metadata\MetadataStripper;
use Tekkenking\Documan\Tests\Support\PhotoWithHiddenData;

/*
|--------------------------------------------------------------------------
| Removing hidden data from images
|--------------------------------------------------------------------------
*/

function exifOf(string $bytes): array
{
    $path = PhotoWithHiddenData::write($bytes);
    $exif = @exif_read_data($path) ?: [];
    @unlink($path);

    return $exif;
}

it('reads the photo it is given as a phone would write it', function () {
    $exif = exifOf(PhotoWithHiddenData::jpeg());

    expect($exif['Make'])->toBe('Canon')
        ->and($exif['Orientation'])->toBe(6)
        ->and($exif['GPSLatitudeRef'])->toBe('N');
});

it("'location' removes the GPS position and keeps the camera and orientation", function (bool $littleEndian) {
    $original = PhotoWithHiddenData::jpeg($littleEndian);
    $cleaned = MetadataStripper::clean($original, MetadataStripper::LOCATION);
    $exif = exifOf($cleaned);

    expect($exif)->not->toHaveKeys(['GPSLatitude', 'GPSLatitudeRef', 'GPSLongitude'])
        ->and($exif['Make'])->toBe('Canon')
        ->and($exif['Orientation'])->toBe(6)
        ->and(strlen($cleaned))->toBe(strlen($original));
})->with(['big-endian' => false, 'little-endian' => true]);

it("'all' removes everything but the orientation", function (bool $littleEndian) {
    $exif = exifOf(MetadataStripper::clean(PhotoWithHiddenData::jpeg($littleEndian), MetadataStripper::ALL));

    expect($exif)->not->toHaveKeys(['GPSLatitude', 'Make'])
        ->and($exif['Orientation'])->toBe(6);
})->with(['big-endian' => false, 'little-endian' => true]);

it('leaves the pixels untouched', function () {
    $original = PhotoWithHiddenData::jpeg();
    $cleaned = MetadataStripper::clean($original, MetadataStripper::ALL);
    $scan = strpos($original, "\xFF\xDA");

    expect(substr($cleaned, $scan))->toBe(substr($original, $scan))
        ->and(getimagesizefromstring($cleaned))->toMatchArray([0 => 64, 1 => 32]);
});

it('blanks XMP that repeats the GPS position', function () {
    $cleaned = MetadataStripper::clean(PhotoWithHiddenData::jpeg(withXmp: true), MetadataStripper::LOCATION);

    expect($cleaned)->not->toContain('GPSLatitude')
        ->and($cleaned)->not->toContain('http://ns.adobe.com/xap/1.0/');
});

it('removes more rather than less when the GPS section is broken', function () {
    $tiff = PhotoWithHiddenData::tiff();
    //Point the GPS directory past the end of the block.
    $broken = substr_replace($tiff, pack('N', 9999), 8 + 2 + 2 * 12 + 8, 4);

    expect(Exif::withoutGps($broken))->toBeNull();

    $cleaned = MetadataStripper::clean("\xFF\xD8".PhotoWithHiddenData::app1("Exif\0\0".$broken)."\xFF\xD9", MetadataStripper::LOCATION);

    expect($cleaned)->not->toContain(pack('N', PhotoWithHiddenData::SECONDS))
        ->and($cleaned)->not->toContain('Canon');
});

it('cleans the GPS position from an image embedded after the main one', function () {
    //iPhones store extra images after the main one, each with its own EXIF.
    $embedded = "\xFF\xD8".PhotoWithHiddenData::app1("Exif\0\0".PhotoWithHiddenData::tiff(true))."\xFF\xD9";
    $cleaned = MetadataStripper::clean(PhotoWithHiddenData::jpeg().$embedded, MetadataStripper::LOCATION);

    expect($cleaned)->not->toContain(pack('V', PhotoWithHiddenData::SECONDS))
        ->and($cleaned)->not->toContain(pack('N', PhotoWithHiddenData::SECONDS));
});

it('cleans the EXIF and text chunks of a PNG', function () {
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    $end = strrpos($png, 'IEND') - 4;
    $tagged = substr($png, 0, $end)
        .$chunk('eXIf', PhotoWithHiddenData::tiff())
        .$chunk('tEXt', "Comment\0taken at home")
        .substr($png, $end);

    $location = MetadataStripper::clean($tagged, MetadataStripper::LOCATION);
    $all = MetadataStripper::clean($tagged, MetadataStripper::ALL);

    expect($location)->not->toContain(pack('N', PhotoWithHiddenData::SECONDS))
        ->and($location)->toContain('Canon')
        ->and($all)->not->toContain('Canon')
        ->and($all)->not->toContain('taken at home')
        ->and(imagecreatefromstring($all))->not->toBeFalse()
        ->and(imagecreatefromstring($location))->not->toBeFalse();
});

it('cleans the EXIF and XMP chunks of a WebP in place', function () {
    $chunk = fn (string $type, string $data) => $type.pack('V', strlen($data)).$data.(strlen($data) % 2 ? "\0" : '');
    $xmp = '<x:xmpmeta><rdf:Description exif:GPSLatitude="6,27.2N"/></x:xmpmeta>'.str_repeat(' ', 60);
    $body = 'WEBP'.$chunk('VP8X', str_repeat("\0", 10)).$chunk('EXIF', PhotoWithHiddenData::tiff()).$chunk('XMP ', $xmp);
    $webp = 'RIFF'.pack('V', strlen($body)).$body;

    $cleaned = MetadataStripper::clean($webp, MetadataStripper::LOCATION);

    expect(strlen($cleaned))->toBe(strlen($webp))
        ->and($cleaned)->not->toContain(pack('N', PhotoWithHiddenData::SECONDS))
        ->and($cleaned)->not->toContain('GPSLatitude')
        ->and($cleaned)->toContain('Canon');
});

it('leaves a GIF as it is', function () {
    $gif = base64_decode('R0lGODlhAQABAAAAACw=');

    expect(MetadataStripper::clean($gif, MetadataStripper::ALL))->toBe($gif);
});

it('reads every accepted way of writing the mode', function () {
    expect(MetadataStripper::mode('all'))->toBe('all')
        ->and(MetadataStripper::mode(true))->toBe('all')
        ->and(MetadataStripper::mode('location'))->toBe('location')
        ->and(MetadataStripper::mode(false))->toBeNull()
        ->and(MetadataStripper::mode(null))->toBeNull();
});

it('refuses a mode it does not know', function () {
    MetadataStripper::mode('gps');
})->throws(DocumanException::class);

it('cleans the Exif and XMP items of an AVIF in place', function (bool $inIdat) {
    $avif = PhotoWithHiddenData::avif($inIdat);
    $location = MetadataStripper::clean($avif, MetadataStripper::LOCATION);
    $all = MetadataStripper::clean($avif, MetadataStripper::ALL);

    expect($avif)->toContain(pack('N', PhotoWithHiddenData::SECONDS))
        ->and(strlen($location))->toBe(strlen($avif))
        ->and($location)->not->toContain(pack('N', PhotoWithHiddenData::SECONDS))
        ->and($location)->not->toContain('GPSLatitude')
        ->and($location)->toContain('Canon')
        ->and($all)->not->toContain('Canon')
        ->and($all)->toContain(PhotoWithHiddenData::PICTURE);
})->with(['in mdat' => false, 'in idat' => true]);

it('refuses an AVIF whose hidden data it cannot find', function () {
    $avif = PhotoWithHiddenData::avif();
    //Make the 'meta' box claim to run past the end of the file.
    $broken = substr_replace($avif, pack('N', 99999), strpos($avif, 'meta') - 4, 4);

    MetadataStripper::clean($broken, MetadataStripper::LOCATION);
})->throws(DocumanException::class, 'could not find where this AVIF or HEIC keeps its hidden data');

it('tells an AVIF from other files that start with ftyp', function () {
    $mp4 = pack('N', 20).'ftypisom'.pack('N', 0).'mp41';

    expect(\Tekkenking\Documan\Metadata\AvifMetadata::isAvif(PhotoWithHiddenData::avif()))->toBeTrue()
        ->and(\Tekkenking\Documan\Metadata\AvifMetadata::isAvif($mp4))->toBeFalse()
        ->and(MetadataStripper::clean($mp4, MetadataStripper::ALL))->toBe($mp4);
});

it('refuses an AVIF with an empty item list, rather than reading past it', function () {
    $ftyp = pack('N', 20).'ftypavif'.pack('N', 0).'mif1';
    $meta = pack('N', 12 + 8).'meta'."\0\0\0\0".pack('N', 8).'iinf';

    MetadataStripper::clean($ftyp.$meta, MetadataStripper::ALL);
})->throws(DocumanException::class, 'could not find where this AVIF or HEIC keeps its hidden data');

it('refuses an AVIF with an empty location list, rather than reading past it', function () {
    $avif = PhotoWithHiddenData::avif();
    $iloc = strpos($avif, 'iloc') - 4;
    $size = unpack('N', substr($avif, $iloc, 4))[1];
    $cut = substr_replace($avif, pack('N', 8).'iloc', $iloc, $size);
    $meta = strpos($cut, 'meta') - 4;
    $cut = substr_replace($cut, pack('N', unpack('N', substr($cut, $meta, 4))[1] - ($size - 8)), $meta, 4);

    MetadataStripper::clean($cut, MetadataStripper::ALL);
})->throws(DocumanException::class, 'could not find where this AVIF or HEIC keeps its hidden data');
