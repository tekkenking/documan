<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\ImageResizer;

/*
|--------------------------------------------------------------------------
| outputAvif: a .avif copy next to every resized image, like outputWebp
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    config()->set('documan', array_merge(require __DIR__.'/../../config/documan.php', ['disk' => 'testing']));
    Storage::fake('testing');
});

function imagickWritesAvif(): bool
{
    return extension_loaded('imagick') && \Imagick::queryFormats('AVIF') !== [];
}

function gdWritesAvif(): bool
{
    return function_exists('imageavif') && (imagetypes() & IMG_AVIF) !== 0;
}

/** Whether the engine documan picks on this machine can write AVIF. */
function engineWritesAvif(): bool
{
    return extension_loaded('imagick') ? imagickWritesAvif() : gdWritesAvif();
}

function avifPhoto(): UploadedFile
{
    //Noisy, like a photo, so quality makes a difference to the size.
    mt_srand(7);
    $image = imagecreatetruecolor(900, 600);
    for ($i = 0; $i < 4000; $i++) {
        $x = mt_rand(0, 899);
        $y = mt_rand(0, 599);
        imagefilledrectangle($image, $x, $y, $x + mt_rand(2, 30), $y + mt_rand(2, 30), (int) imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
    }
    $path = tempnam(sys_get_temp_dir(), 'documan_avif_').'.jpg';
    imagejpeg($image, $path, 95);

    return new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true);
}

function isAvif(string $bytes): bool
{
    return in_array(substr($bytes, 4, 8), ['ftypavif', 'ftypavis'], true);
}

function resizerOn(bool $imagick): ImageResizer
{
    $resizer = new ImageResizer('testing');
    (fn () => $this->useImagick = $imagick)->call($resizer);

    return $resizer;
}

it('saves a .avif copy next to every resized image', function () {
    config()->set('documan.outputAvif', true);

    $result = (new Documan('testing'))->medium()->thumbnail()->upload_without_request(avifPhoto());
    $disk = Storage::disk('testing');
    $avifs = array_values(array_filter($disk->allFiles(), fn ($f) => str_ends_with($f, '.avif')));

    expect($avifs)->toHaveCount(2)
        ->and(isAvif($disk->get($avifs[0])))->toBeTrue()
        ->and($disk->exists('medium_'.preg_replace('/\.jpg$/', '.avif', $result['base_name'])))->toBeTrue()
        ->and(array_filter($disk->allFiles(), fn ($f) => str_ends_with($f, '.webp')))->toBe([]);
})->skip(fn () => !engineWritesAvif(), 'This image engine cannot write AVIF.');

it('makes no .avif copy when outputAvif is off, which is the default', function () {
    expect(config('documan.outputAvif'))->toBeFalse();

    (new Documan('testing'))->medium()->upload_without_request(avifPhoto());

    expect(array_filter(Storage::disk('testing')->allFiles(), fn ($f) => str_ends_with($f, '.avif')))->toBe([]);
});

it('saves both copies, and deletes them with the rest', function () {
    config()->set('documan.outputWebp', true);
    config()->set('documan.outputAvif', true);

    $result = (new Documan('testing'))->medium()->custom(120, 120)->upload_without_request(avifPhoto());
    $files = Storage::disk('testing')->allFiles();

    expect(array_filter($files, fn ($f) => str_ends_with($f, '.avif')))->toHaveCount(2)
        ->and(array_filter($files, fn ($f) => str_ends_with($f, '.webp')))->toHaveCount(2);

    (new Documan('testing'))->delete($result['base_name']);

    expect(Storage::disk('testing')->allFiles())->toBe([]);
})->skip(fn () => !engineWritesAvif(), 'This image engine cannot write AVIF.');

it('leaves no .avif copy behind when a multi-file upload fails', function () {
    config()->set('documan.outputAvif', true);
    $files = [avifPhoto(), UploadedFile::fake()->createWithContent('x.php', '<?php echo 1;')];

    try {
        (new Documan('testing'))->medium()->upload_without_request($files);
        $this->fail('The upload should have been refused.');
    } catch (DocumanException) {
        expect(Storage::disk('testing')->allFiles())->toBe([]);
    }
})->skip(fn () => !engineWritesAvif(), 'This image engine cannot write AVIF.');

it('uses avifQuality, so a lower number makes a smaller file', function (bool $imagick) {
    if (!($imagick ? imagickWritesAvif() : gdWritesAvif())) {
        $this->markTestSkipped('This image engine cannot write AVIF.');
    }
    config()->set('documan.outputAvif', true);
    $source = (string) avifPhoto()->getRealPath();
    $sizes = [];

    foreach ([90, 40] as $quality) {
        config()->set('documan.avifQuality', $quality);
        resizerOn($imagick)->resizeAndPreserveExif($source, "q$quality.jpg", 800);
        $sizes[$quality] = Storage::disk('testing')->size("q$quality.avif");
    }

    expect($sizes[40])->toBeLessThan($sizes[90]);
})->with([
    'imagick' => [true],
    'gd' => [false],
]);

it('skips the copy and logs a warning when the engine cannot write AVIF', function () {
    config()->set('documan.outputAvif', true);
    Log::shouldReceive('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'cannot write AVIF'));

    resizerOn(false)->resizeAndPreserveExif((string) avifPhoto()->getRealPath(), 'photo.jpg', 800);

    expect(Storage::disk('testing')->exists('photo.jpg'))->toBeTrue()
        ->and(Storage::disk('testing')->exists('photo.avif'))->toBeFalse();
})->skip(fn () => gdWritesAvif(), 'GD here can write AVIF.');

it('names the copies, and skips one in the image\'s own format', function () {
    expect(ImageResizer::copiesSwitchedOn('medium_a.jpg', ['outputWebp' => true, 'outputAvif' => true]))
        ->toBe(['webp' => 'medium_a.webp', 'avif' => 'medium_a.avif'])
        ->and(ImageResizer::copiesSwitchedOn('medium_a.webp', ['outputWebp' => true, 'outputAvif' => true]))
        ->toBe(['avif' => 'medium_a.avif'])
        ->and(ImageResizer::copiesSwitchedOn('medium_a.jpg', ['outputWebp' => false]))->toBe([])
        ->and(ImageResizer::possibleCopies('medium_a.png'))->toBe(['medium_a.webp', 'medium_a.avif']);
});
