<?php

declare(strict_types=1);

use Tekkenking\Documan\Ai\ImageForAi;
use Tekkenking\Documan\Metadata\MetadataStripper;
use Tekkenking\Documan\Tests\Support\PhotoWithHiddenData;

/*
|--------------------------------------------------------------------------
| The copy of an image sent to an AI model
|--------------------------------------------------------------------------
*/

it('makes an upright, smaller JPEG with no hidden data, with Imagick and with GD', function (bool $imagick) {
    if ($imagick && !extension_loaded('imagick')) {
        $this->markTestSkipped('Imagick is not installed.');
    }

    //The stored copy keeps only the orientation, as uploads do.
    $path = PhotoWithHiddenData::write(MetadataStripper::clean(PhotoWithHiddenData::jpeg(), MetadataStripper::LOCATION));
    $maker = new ImageForAi();
    (fn () => $this->useImagick = $imagick)->call($maker);

    [$bytes, $type] = $maker->make($path, 20, 20);
    @unlink($path);

    expect($type)->toBe('image/jpeg')
        ->and(getimagesizefromstring($bytes))->toMatchArray([0 => 10, 1 => 20])
        ->and($bytes)->not->toContain('Canon')
        ->and($bytes)->not->toContain(pack('N', PhotoWithHiddenData::SECONDS));
})->with(['Imagick' => true, 'GD' => false]);
