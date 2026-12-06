<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\Tests\Support\PhotoWithHiddenData;

/*
|--------------------------------------------------------------------------
| Uploads store images without their hidden data
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    config()->set('documan', array_merge(
        require __DIR__.'/../../config/documan.php',
        ['disk' => 'testing']
    ));
    Storage::fake('testing');
});

function uploadPhoto(Documan $documan): array
{
    $path = PhotoWithHiddenData::write(PhotoWithHiddenData::jpeg(withXmp: true));

    try {
        return $documan->medium()->upload_without_request(new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true));
    } finally {
        @unlink($path);
    }
}

function storedExif(string $name): array
{
    return @exif_read_data(Storage::disk('testing')->path($name)) ?: [];
}

it('stores the original and every size without the GPS position', function () {
    $result = uploadPhoto(new Documan('testing'));

    foreach ($result['variations'] as $name) {
        expect(storedExif($name))->not->toHaveKey('GPSLatitude');
        expect(Storage::disk('testing')->get($name))->not->toContain('GPSLatitude');
    }
});

it("keeps the orientation, so phone photos stay the right way up", function () {
    $result = uploadPhoto(new Documan('testing'));

    expect(storedExif($result['variations']['original'])['Orientation'])->toBe(6);
});

it("removes the camera details in 'all' mode, the published default", function () {
    $result = uploadPhoto(new Documan('testing'));

    expect(storedExif($result['variations']['original']))->not->toHaveKey('Make');
});

it("keeps the camera details in 'location' mode", function () {
    $result = uploadPhoto((new Documan('testing'))->stripMetadata('location'));

    expect(storedExif($result['variations']['original'])['Make'])->toBe('Canon');
});

it('removes only the GPS position for a config published before the setting existed', function () {
    $config = config('documan');
    unset($config['strip_metadata']);
    config()->set('documan', $config);

    $exif = storedExif(uploadPhoto(new Documan('testing'))['variations']['original']);

    expect($exif)->not->toHaveKey('GPSLatitude')
        ->and($exif['Make'])->toBe('Canon');
});

it('stores the image exactly as uploaded when told to keep its data', function () {
    $result = uploadPhoto((new Documan('testing'))->keepMetadata());

    expect(storedExif($result['variations']['original'])['GPSLatitudeRef'])->toBe('N');
});

it('follows strip_metadata set to false in the config', function () {
    config()->set('documan.strip_metadata', false);

    expect(storedExif(uploadPhoto(new Documan('testing'))['variations']['original']))->toHaveKey('GPSLatitude');
});

it('leaves no temporary files behind', function () {
    $before = glob(sys_get_temp_dir().'/documan_clean_*') ?: [];

    uploadPhoto(new Documan('testing'));

    expect(glob(sys_get_temp_dir().'/documan_clean_*') ?: [])->toBe($before);
});
