<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\ImageResizer;
use Tekkenking\Documan\Metadata\MetadataStripper;
use Tekkenking\Documan\Tests\Support\PhotoWithHiddenData;

/*
|--------------------------------------------------------------------------
| HEIC, the iPhone's photo format: accepted, cleaned and stored as JPEG
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    config()->set('documan', array_merge(require __DIR__.'/../../config/documan.php', ['disk' => 'testing']));
    Storage::fake('testing');
});

/** A real 120×80 HEIC, made by macOS, with a camera name and a GPS position in its Exif. */
function heicUpload(): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'documan_heic_');
    copy(__DIR__.'/../fixtures/gps-photo.heic', $path);

    return new UploadedFile($path, 'IMG_0001.HEIC', null, null, true);
}

it('stores a HEIC upload as a JPEG, with its sizes', function () {
    $result = (new Documan('testing'))->custom(60, 40)->upload_without_request(heicUpload());
    $disk = Storage::disk('testing');

    expect($result['base_name'])->toEndWith('.jpg')
        ->and(substr($disk->get($result['base_name']), 0, 3))->toBe("\xFF\xD8\xFF")
        ->and(getimagesizefromstring($disk->get($result['base_name']))[0])->toBe(120)
        ->and($result['variations']['custom'])->toBe('custom_'.$result['base_name'])
        ->and(getimagesizefromstring($disk->get($result['variations']['custom']))[0])->toBeLessThanOrEqual(60);
})->skip(fn () => !ImageResizer::engineReads('heic'), 'This image engine cannot read HEIC.');

it('removes the GPS position from a HEIC upload, keeping the camera in location mode', function () {
    $result = (new Documan('testing'))->stripMetadata('location')->upload_without_request(heicUpload());
    $stored = Storage::disk('testing')->get($result['base_name']);

    expect(file_get_contents(__DIR__.'/../fixtures/gps-photo.heic'))->toContain(pack('N', PhotoWithHiddenData::SECONDS))
        ->and($stored)->not->toContain(pack('N', PhotoWithHiddenData::SECONDS))
        ->and($stored)->toContain('Canon');
})->skip(fn () => !ImageResizer::engineReads('heic'), 'This image engine cannot read HEIC.');

it('lets Documan::fileType(\'image\') through a HEIC the server can open', function () {
    $error = Validator::make(['photo' => heicUpload()], ['photo' => [Documan::fileType('image')]])->errors()->first('photo');

    expect($error)->toBe('');
})->skip(fn () => !ImageResizer::engineReads('heic'), 'This image engine cannot read HEIC.');

it('asks for a JPEG when the server cannot open HEIC', function () {
    $error = Validator::make(['photo' => heicUpload()], ['photo' => [Documan::fileType('image')]])->errors()->first('photo');

    expect($error)->toBe("The photo is a HEIC photo, which can't be opened here. Please upload it as a JPEG or PNG.")
        ->and(fn () => (new Documan('testing'))->upload_without_request(heicUpload()))
        ->toThrow(DocumanException::class, 'cannot read HEIC images');
})->skip(fn () => ImageResizer::engineReads('heic'), 'This image engine can read HEIC.');

it('removes the GPS position from a HEIC kept as it is, for other packages', function () {
    $bytes = file_get_contents(__DIR__.'/../fixtures/gps-photo.heic');
    $location = MetadataStripper::clean($bytes, MetadataStripper::LOCATION);
    $path = Documan::removeHiddenData(heicUpload());

    expect(strlen($location))->toBe(strlen($bytes))
        ->and($location)->not->toContain(pack('N', PhotoWithHiddenData::SECONDS))
        ->and($location)->toContain('Canon')
        ->and(file_get_contents($path))->not->toContain('Canon')
        ->and(file_get_contents($path))->not->toContain(pack('N', PhotoWithHiddenData::SECONDS));
});

it('refuses a huge HEIC before decoding it', function () {
    config()->set('documan.maxImagePixels', 5000);

    (new Documan('testing'))->upload_without_request(heicUpload());
})->throws(DocumanException::class, 'exceeds the configured maximum pixel count')
    ->skip(fn () => !ImageResizer::engineReads('heic'), 'This image engine cannot read HEIC.');
