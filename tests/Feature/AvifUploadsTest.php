<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\Tests\Support\PhotoWithHiddenData;

/*
|--------------------------------------------------------------------------
| AVIF uploads: accepted, cleaned and resized like the other images
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    config()->set('documan', array_merge(require __DIR__.'/../../config/documan.php', ['disk' => 'testing']));
    Storage::fake('testing');
});

/** A real 120×80 AVIF photo with a GPS position in its Exif and XMP. */
function avifUpload(): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'documan_avif_up_');
    copy(__DIR__.'/../fixtures/gps-photo.avif', $path);

    return new UploadedFile($path, 'photo.avif', null, null, true);
}

/** Whether the engine documan picks on this machine can open an AVIF. */
function engineReadsAvif(): bool
{
    return extension_loaded('imagick')
        ? \Imagick::queryFormats('AVIF') !== []
        : function_exists('imagecreatefromavif');
}

it('accepts an AVIF upload and makes its sizes as AVIF', function () {
    $result = (new Documan('testing'))->custom(60, 40)->upload_without_request(avifUpload());
    $disk = Storage::disk('testing');
    $size = $disk->get($result['variations']['custom']);

    expect($result['base_name'])->toEndWith('.avif')
        ->and($result['variations']['custom'])->toBe('custom_'.$result['base_name'])
        ->and(substr($size, 4, 8))->toBe('ftypavif')
        ->and(getimagesizefromstring($size)[0])->toBeLessThanOrEqual(60);
})->skip(fn () => !engineReadsAvif(), 'This image engine cannot read AVIF.');

it('removes the GPS position from an AVIF upload', function () {
    $result = (new Documan('testing'))->upload_without_request(avifUpload());
    $stored = Storage::disk('testing')->get($result['base_name']);

    expect(file_get_contents(__DIR__.'/../fixtures/gps-photo.avif'))->toContain(pack('N', PhotoWithHiddenData::SECONDS))
        ->and($stored)->not->toContain(pack('N', PhotoWithHiddenData::SECONDS))
        ->and($stored)->not->toContain('GPSLatitude')
        ->and(strlen($stored))->toBe(filesize(__DIR__.'/../fixtures/gps-photo.avif'));
});

it('lets Documan::fileType(\'image\') through an AVIF', function () {
    $errors = Validator::make(['photo' => avifUpload()], ['photo' => [Documan::fileType('image')]])->errors();

    expect($errors->first('photo'))->toBe('');
});

it('says plainly when the image engine cannot read AVIF', function () {
    (new Documan('testing'))->custom(60, 40)->upload_without_request(avifUpload());
})->throws(DocumanException::class, 'cannot read AVIF images')
    ->skip(fn () => engineReadsAvif(), 'This image engine can read AVIF.');

it('refuses an AVIF when the config does not list it', function () {
    config()->set('documan.allowedFileExtensions.image', ['jpg', 'png', 'jpeg', 'gif', 'webp']);

    (new Documan('testing'))->upload_without_request(avifUpload());
})->throws(DocumanException::class);

it('says plainly when GD cannot read AVIF, wherever it can be tried', function () {
    $resizer = new \Tekkenking\Documan\ImageResizer('testing');
    (fn () => $this->useImagick = false)->call($resizer);

    $resizer->resizeAndPreserveExif(avifUpload(), 'photo.avif', 60);
})->throws(DocumanException::class, 'GD on this server cannot read AVIF images.')
    ->skip(fn () => function_exists('imagecreatefromavif'), 'GD here can read AVIF.');
