<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\ImageResizer;
use Tekkenking\Documan\Tests\Support\PhotoWithHiddenData;

/*
|--------------------------------------------------------------------------
| as() before an upload: store the original and every size in one format
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    config()->set('documan', array_merge(require __DIR__.'/../../config/documan.php', ['disk' => 'testing']));
    config()->set('documan.defaultReturn', 'object');
    Storage::fake('testing');
});

function convertJpeg(): UploadedFile
{
    return new UploadedFile(PhotoWithHiddenData::write(PhotoWithHiddenData::jpeg(orientation: 1)), 'phone.jpg', null, null, true);
}

/** A 40×40 PNG whose left half is see-through. */
function seeThroughPng(): string
{
    $image = imagecreatetruecolor(40, 40);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledrectangle($image, 20, 0, 39, 39, (int) imagecolorallocate($image, 0, 0, 200));
    $path = tempnam(sys_get_temp_dir(), 'documan_png_').'.png';
    imagepng($image, $path);

    return $path;
}

function storedBytes(string $name): string
{
    return Storage::disk('testing')->get($name);
}

it('stores the original and every size as WebP', function () {
    $result = (new Documan('testing'))->as('webp')->medium()->upload_without_request(convertJpeg());

    expect($result->baseName)->toEndWith('.webp')
        ->and($result->variations['medium'])->toEndWith('.webp')
        ->and(substr(storedBytes($result->baseName), 8, 4))->toBe('WEBP')
        ->and(substr(storedBytes($result->variations['medium']), 8, 4))->toBe('WEBP')
        ->and(storedBytes($result->baseName))->not->toContain(pack('N', PhotoWithHiddenData::SECONDS));
});

it('stores a PNG as JPEG, with see-through areas turned white', function () {
    $result = (new Documan('testing'))->as('jpeg')->upload_without_request(new UploadedFile(seeThroughPng(), 'logo.png', null, null, true));
    $image = imagecreatefromstring(storedBytes($result->baseName));
    $corner = imagecolorsforindex($image, imagecolorat($image, 2, 2));

    expect($result->baseName)->toEndWith('.jpg')
        ->and(substr(storedBytes($result->baseName), 0, 3))->toBe("\xFF\xD8\xFF")
        ->and($corner['red'])->toBeGreaterThan(240)
        ->and($corner['green'])->toBeGreaterThan(240);
});

it('stores a JPEG as PNG', function () {
    $result = (new Documan('testing'))->as('png')->upload_without_request(convertJpeg());

    expect($result->baseName)->toEndWith('.png')
        ->and(substr(storedBytes($result->baseName), 1, 3))->toBe('PNG');
});

it('stores as AVIF', function () {
    $result = (new Documan('testing'))->as('avif')->medium()->upload_without_request(convertJpeg());

    expect($result->baseName)->toEndWith('.avif')
        ->and(substr(storedBytes($result->variations['medium']), 4, 8))->toBe('ftypavif');
})->skip(fn () => !ImageResizer::engineWrites('avif'), 'This image engine cannot write AVIF.');

it('stores an iPhone photo in the format asked for, not JPEG', function () {
    $path = tempnam(sys_get_temp_dir(), 'documan_heic_');
    copy(__DIR__.'/../fixtures/gps-photo.heic', $path);

    $result = (new Documan('testing'))->as('webp')->upload_without_request(new UploadedFile($path, 'IMG_1.HEIC', null, null, true));

    expect($result->baseName)->toEndWith('.webp')
        ->and(storedBytes($result->baseName))->not->toContain(pack('N', PhotoWithHiddenData::SECONDS));
})->skip(fn () => !ImageResizer::engineReads('heic'), 'This image engine cannot read HEIC.');

it('lists the stored format and the copies in copies()', function () {
    config()->set('documan.outputAvif', true);

    $copies = (new Documan('testing'))->as('webp')->medium()->upload_without_request(convertJpeg())->copies();
    $avif = ImageResizer::engineWrites('avif');

    expect($copies->hasFormat('webp'))->toBeTrue()
        ->and($copies->hasFormat('jpg'))->toBeFalse()
        ->and($copies->size('medium')->hasFormat('avif'))->toBe($avif)
        ->and($copies->size('original')->hasFormat('avif'))->toBeFalse();
});

it('stores a document as it is', function () {
    $pdf = UploadedFile::fake()->createWithContent('report.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

    expect((new Documan('testing'))->as('webp')->upload_without_request($pdf)->baseName)->toEndWith('.pdf');
});

it('refuses a format it cannot store, before storing anything', function (string|array $format, string $message) {
    expect(fn () => (new Documan('testing'))->as($format)->upload_without_request(convertJpeg()))
        ->toThrow(DocumanException::class, $message)
        ->and(Storage::disk('testing')->allFiles())->toBe([]);
})->with([
    'gif' => ['gif', "documan can store images as jpg, png, webp or avif, not 'gif'."],
    'a list' => [['webp', 'avif'], "To upload, as() takes one format, such as as('webp')."],
]);

it('refuses a huge image before converting it', function () {
    config()->set('documan.maxImagePixels', 500);

    expect(fn () => (new Documan('testing'))->as('webp')->upload_without_request(convertJpeg()))
        ->toThrow(DocumanException::class, 'exceeds the configured maximum pixel count')
        ->and(Storage::disk('testing')->allFiles())->toBe([]);
});

it('converts with GD too', function () {
    $resizer = new ImageResizer('testing');
    (fn () => $this->useImagick = false)->call($resizer);

    $webp = $resizer->convert(PhotoWithHiddenData::write(PhotoWithHiddenData::jpeg(orientation: 1)), 'webp');
    $jpeg = $resizer->convert(seeThroughPng(), 'jpg');
    $corner = imagecolorsforindex($image = imagecreatefromjpeg($jpeg), imagecolorat($image, 2, 2));

    expect(substr((string) file_get_contents($webp), 8, 4))->toBe('WEBP')
        ->and($corner['red'])->toBeGreaterThan(240);
    @unlink($webp);
    @unlink($jpeg);
});
