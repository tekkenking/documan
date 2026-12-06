<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Tekkenking\Documan\Ai\DocumanAiException;
use Tekkenking\Documan\Ai\Redactor;
use Tekkenking\Documan\Ai\UploadRejected;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\Tests\Support\PhotoWithHiddenData;

/*
|--------------------------------------------------------------------------
| documan's features on files another package stores
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    config()->set('documan', require __DIR__.'/../../config/documan.php');
    config()->set('documan.ai.enabled', true);
    Http::preventStrayRequests();
});

/** A 400×200 PNG, red on the left and blue on the right, as an upload. */
function otherPackageUpload(): UploadedFile
{
    $image = imagecreatetruecolor(400, 200);
    imagefilledrectangle($image, 0, 0, 199, 199, (int) imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 200, 0, 399, 199, (int) imagecolorallocate($image, 0, 0, 255));
    $path = tempnam(sys_get_temp_dir(), 'documan_other_').'.png';
    imagepng($image, $path);
    imagedestroy($image);

    return new UploadedFile($path, 'halves.png', 'image/png', null, true);
}

/** Something with a stream() method, as a Spatie Media Library item has. */
function mediaItemFor(string $path): object
{
    return new class ($path) {
        public function __construct(private string $path)
        {
        }

        /** @return resource */
        public function stream()
        {
            return fopen($this->path, 'rb');
        }
    };
}

function pixelAt(string $path, int $x, int $y): array
{
    $image = imagecreatefromstring((string) file_get_contents($path));

    return imagecolorsforindex($image, imagecolorat($image, $x, $y));
}

it('describes and reads a file in one request, without storing anything', function () {
    $ai = Documan::fakeAi([
        'describe' => ['alt' => 'A red and blue card', 'description' => 'Two colours.', 'tags' => ['card']],
        'extract' => ['name' => 'TEMITAYO ADEYEMI'],
    ]);

    $result = Documan::analyze(otherPackageUpload())->describe()->extract(['name'])->run();

    expect($result['describe']['alt'])->toBe('A red and blue card')
        ->and($result['extract'])->toBe(['name' => 'TEMITAYO ADEYEMI'])
        ->and($result['connection'])->toBe('claude');
    $ai->assertSentCount(1);
});

it('reads a path, or a Media Library item through its stream', function () {
    $ai = Documan::fakeAi(['classify' => ['label' => 'card']]);
    $path = otherPackageUpload()->getRealPath();
    $copies = fn () => count(glob(sys_get_temp_dir().'/documan_read_*') ?: []);
    $before = $copies();

    expect(Documan::analyze($path)->classify(['card', 'receipt'])->run()['classify']['label'])->toBe('card')
        ->and(Documan::analyze(mediaItemFor($path))->classify(['card', 'receipt'])->run()['classify']['label'])->toBe('card')
        ->and($copies())->toBe($before);
    $ai->assertSentCount(2);
});

it('reports a failed check by default, without throwing', function () {
    Documan::fakeAi(['verify' => ['passed' => false, 'reason' => 'This is a passport.']]);

    $result = Documan::analyze(otherPackageUpload())->verifyIf('a driver licence')->run();

    expect($result['verify']['passed'])->toBeFalse()
        ->and($result['verify']['reason'])->toBe('This is a passport.');
});

it('throws UploadRejected for a failed check when asked to reject', function () {
    Documan::fakeAi(['verify' => ['passed' => false, 'reason' => 'This is a passport.']]);

    Documan::analyze(otherPackageUpload())->verifyIf('a driver licence')->describe()->onFailedCheck('reject')->run();
})->throws(UploadRejected::class, 'This is a passport.');

it('refuses a file with a check when the AI is down, and reports the failure otherwise', function () {
    Documan::fakeAi()->failWith(new \RuntimeException('the provider is down'));

    expect(fn () => Documan::analyze(otherPackageUpload())->readable()->onFailedCheck('reject')->run())
        ->toThrow(UploadRejected::class, 'could not be checked right now')
        ->and(fn () => Documan::analyze(otherPackageUpload())->describe()->run())
        ->toThrow(DocumanAiException::class, 'the provider is down');
});

it('only analyses images and PDFs', function () {
    Documan::fakeAi();
    $csv = tempnam(sys_get_temp_dir(), 'documan_csv_');
    file_put_contents($csv, "name,total\nTemitayo,12\n");

    expect(fn () => Documan::analyze($csv)->describe()->run())->toThrow(DocumanException::class, 'Only images and PDFs')
        ->and(fn () => Documan::analyze($csv)->readable()->onFailedCheck('reject')->run())->toThrow(UploadRejected::class);
});

it('needs AI on, something to ask, and a file it can read', function () {
    expect(fn () => Documan::analyze(otherPackageUpload())->run())->toThrow(DocumanException::class, 'Ask for something first')
        ->and(fn () => Documan::analyze('/no/such/file.jpg')->describe()->run())->toThrow(DocumanException::class, 'a path to a readable file');

    config()->set('documan.ai.enabled', false);
    expect(fn () => Documan::analyze(otherPackageUpload())->describe()->run())->toThrow(DocumanException::class, 'AI features are off');
});

it('suggests a whole file name with the right extension', function () {
    Documan::fakeAi(['name' => ['words' => 'red and blue card 1234']]);

    $result = Documan::analyze(otherPackageUpload())->suggestName()->run();

    expect($result['name']['suggested'])->toBe('red-and-blue-card')
        ->and($result['name']['file_name'])->toMatch('/^red-and-blue-card-[a-z0-9]{6}\.png$/');
});

it('gives the focus point for cropping', function () {
    Documan::fakeAi(['focus' => ['x' => 0.8, 'y' => 0.4]]);

    expect(Documan::analyze(otherPackageUpload())->focus()->run()['focus'])->toBe(['x' => 0.8, 'y' => 0.4, 'left' => 320, 'top' => 80]);

    //A phone photo stored on its side, with a note to turn it: pixels are of the upright photo.
    $photo = PhotoWithHiddenData::write(PhotoWithHiddenData::jpeg(orientation: 6));
    [$width, $height] = getimagesize($photo);
    $focus = Documan::analyze($photo)->focus()->run()['focus'];
    expect([$focus['left'], $focus['top']])->toBe([(int) round(0.8 * $height), (int) round(0.4 * $width)]);
    @unlink($photo);
});

it('saves a blacked-out copy to a local path and leaves the original alone', function () {
    Documan::fakeAi(['redact' => ['areas' => [['kind' => 'faces', 'x' => 0.1, 'y' => 0.2, 'width' => 0.2, 'height' => 0.3]]]]);
    $upload = otherPackageUpload();

    $copy = Documan::analyze($upload)->redact(['faces'])->run()['redact']['path'];

    expect($copy)->toBeFile()->toEndWith('.png')
        ->and(pixelAt($copy, 80, 70))->toMatchArray(['red' => 0, 'green' => 0, 'blue' => 0])
        ->and(pixelAt($copy, 10, 10)['red'])->toBeGreaterThan(200)
        ->and(pixelAt($upload->getRealPath(), 80, 70)['red'])->toBeGreaterThan(200);
    @unlink($copy);
});

it('saves the blacked-out copy with GD as well', function () {
    $source = otherPackageUpload()->getRealPath();
    $target = tempnam(sys_get_temp_dir(), 'documan_gd_').'.png';
    $redactor = new Redactor();
    (fn () => $this->useImagick = false)->call($redactor);

    $redactor->saveAs($source, $target, [['x' => 0.1, 'y' => 0.2, 'width' => 0.2, 'height' => 0.3]]);

    expect(pixelAt($target, 80, 70))->toMatchArray(['red' => 0, 'green' => 0, 'blue' => 0])
        ->and(pixelAt($target, 10, 10)['red'])->toBeGreaterThan(200);
    @unlink($target);
});

it('removes the GPS position from an upload in place', function () {
    $path = PhotoWithHiddenData::write(PhotoWithHiddenData::jpeg(withXmp: true));
    $upload = new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true);
    expect(@exif_read_data($path) ?: [])->toHaveKey('GPSLatitude');

    expect(Documan::removeHiddenData($upload))->toBe($upload->getRealPath())
        ->and(@exif_read_data($path) ?: [])->not->toHaveKey('GPSLatitude')
        ->and((string) file_get_contents($path))->not->toContain('GPSLatitude');
    @unlink($path);
});

it('keeps camera details when removing only the location', function () {
    $path = PhotoWithHiddenData::write(PhotoWithHiddenData::jpeg());

    Documan::removeHiddenData($path, 'location');

    expect(@exif_read_data($path) ?: [])->not->toHaveKey('GPSLatitude')->toHaveKey('Make');
    @unlink($path);
});

it('will not clean an item another package already stored', function () {
    Documan::removeHiddenData(mediaItemFor(otherPackageUpload()->getRealPath()));
})->throws(DocumanException::class, 'before the file is stored');

it('fingerprints images from any source, and nothing else', function () {
    $path = otherPackageUpload()->getRealPath();
    $csv = tempnam(sys_get_temp_dir(), 'documan_csv_');
    file_put_contents($csv, 'a,b');

    expect(Documan::fingerprint($path))->toMatch('/^[0-9a-f]{16}$/')
        ->and(Documan::fingerprint(mediaItemFor($path)))->toBe(Documan::fingerprint($path))
        ->and(Documan::fingerprint($csv))->toBeNull()
        ->and(Documan::fingerprint('/no/such/file.jpg'))->toBeNull();
});

it('fails validation for an image already uploaded', function () {
    $known = [Documan::fingerprint(otherPackageUpload())];

    $again = Validator::make(['photo' => otherPackageUpload()], ['photo' => [Documan::notDuplicateOf($known)]]);
    $gradient = imagecreatetruecolor(300, 300);
    for ($x = 0; $x < 300; $x++) {
        imageline($gradient, $x, 0, $x, 299, (int) imagecolorallocate($gradient, (int) ($x * 0.85), (int) ($x * 0.85), (int) ($x * 0.85)));
    }
    $newPath = tempnam(sys_get_temp_dir(), 'documan_new_').'.png';
    imagepng($gradient, $newPath);
    $new = new UploadedFile($newPath, 'new.png', 'image/png', null, true);
    $other = Validator::make(['photo' => $new], ['photo' => [Documan::notDuplicateOf($known)]]);

    expect($again->fails())->toBeTrue()
        ->and($again->errors()->first('photo'))->toBe('This image has already been uploaded.')
        ->and($other->fails())->toBeFalse();
});
