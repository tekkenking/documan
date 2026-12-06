<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\DocumanException;

/*
|--------------------------------------------------------------------------
| as('avif') and as('webp'): links to a size's copy instead of the size
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    config()->set('documan', array_merge(require __DIR__.'/../../config/documan.php', ['disk' => 'testing']));
    Storage::fake('testing');
    foreach (['a.jpg', 'medium_a.jpg', 'medium_a.avif', 'medium_a.webp', 'small_a.jpg'] as $name) {
        Storage::disk('testing')->put($name, 'x');
    }
});

function shownName(Documan $documan): string
{
    return basename((string) $documan);
}

it('links to the copy asked for', function () {
    $documan = (new Documan('testing'))->show('a.jpg');

    expect(shownName($documan->as('avif')->medium()))->toBe('medium_a.avif')
        ->and(shownName($documan->as('webp')->medium()))->toBe('medium_a.webp')
        ->and(shownName($documan->as('AVIF')->medium()))->toBe('medium_a.avif')
        ->and(basename((string) $documan->as('avif')->medium))->toBe('medium_a.avif')
        ->and((new Documan('testing'))->show('a.jpg', true)->as('avif')->medium()->first())->toBe('medium_a.avif');
});

it('falls back to the size, then the original, when there is no copy', function () {
    $documan = (new Documan('testing'))->show('a.jpg');

    expect(shownName($documan->as('avif')->small()))->toBe('small_a.jpg')
        ->and(shownName($documan->as('avif')->thumbnail()))->toBe('a.jpg')
        ->and(shownName($documan->as('avif')->original()))->toBe('a.jpg');
});

it('leaves the object it was called on as it was', function () {
    $documan = (new Documan('testing'))->show('a.jpg');
    $documan->as('avif')->medium();

    expect(basename((string) $documan->medium))->toBe('medium_a.jpg');
});

it('shows the size for a format documan makes no copies in', function () {
    $documan = (new Documan('testing'))->show('a.jpg');

    expect(shownName($documan->as('png')->medium()))->toBe('medium_a.jpg')
        ->and(shownName($documan->as('.gif')->medium()))->toBe('medium_a.jpg')
        ->and(shownName($documan->as('jpg')->medium()))->toBe('medium_a.jpg');
});

it('throws instead of falling back when copyFallback is off', function (string $format, string $message) {
    config()->set('documan.copyFallback', false);
    $documan = (new Documan('testing'))->show('a.jpg');

    expect(shownName($documan->as('avif')->medium()))->toBe('medium_a.avif')
        ->and(shownName($documan->as('jpg')->medium()))->toBe('medium_a.jpg');

    expect(fn () => (string) $documan->as($format)->small())->toThrow(DocumanException::class, $message);
})->with([
    'a copy that was not made' => ['avif', 'small_a.avif is not stored. Turn outputAvif on before uploading.'],
    'a format with no copies' => ['png', 'small_a.png is not stored. documan makes copies only in webp and avif.'],
]);

it('refuses a format that could not be part of a file name', function () {
    (new Documan('testing'))->show('a.jpg')->as('../x');
})->throws(DocumanException::class, "as() takes a format such as 'avif' or 'webp'");

it('signs the link for the copy of a private file on a remote disk', function () {
    config()->set('filesystems.disks.spaces', [
        'driver' => 's3', 'bucket' => 'b', 'region' => 'r', 'key' => 'k', 'secret' => 's',
    ]);
    Storage::fake('spaces');
    Storage::disk('spaces')->buildTemporaryUrlsUsing(fn (string $path) => "https://signed.example.com/{$path}?signature=1");
    Storage::disk('spaces')->put('medium_a.jpg', 'x');
    Storage::disk('spaces')->put('medium_a.avif', 'x');

    $documan = documan('spaces')->visibility('private')->show('a.jpg');

    expect((string) $documan->as('avif')->medium())->toBe('https://signed.example.com/medium_a.avif?signature=1')
        ->and((string) $documan->as('webp')->medium())->toBe('https://signed.example.com/medium_a.jpg?signature=1');
});

it('trusts the copy\'s name when verifyVariantExists is off', function () {
    config()->set('filesystems.disks.spaces', ['driver' => 's3', 'bucket' => 'b', 'region' => 'r', 'key' => 'k', 'secret' => 's']);
    config()->set('documan.verifyVariantExists', false);
    Storage::fake('spaces');
    Storage::disk('spaces')->buildTemporaryUrlsUsing(fn (string $path) => "https://signed.example.com/{$path}");

    $documan = documan('spaces')->visibility('private')->show('a.jpg');

    expect((string) $documan->as('avif')->thumbnail())->toBe('https://signed.example.com/thumbnail_a.avif')
        ->and((string) $documan->as('avif')->original())->toBe('https://signed.example.com/a.jpg');
});

it('throws for the original\'s copy when copyFallback and verifyVariantExists are off', function () {
    config()->set('filesystems.disks.spaces', ['driver' => 's3', 'bucket' => 'b', 'region' => 'r', 'key' => 'k', 'secret' => 's']);
    config()->set('documan.verifyVariantExists', false);
    config()->set('documan.copyFallback', false);
    Storage::fake('spaces');

    (string) documan('spaces')->show('a.jpg')->as('avif')->original();
})->throws(DocumanException::class, 'original_a.avif is not stored.');

it('gives the copy\'s local path with as()', function () {
    $documan = (new Documan('testing'))->show('a.jpg');

    expect(basename($documan->as('avif')->localPath('medium')))->toBe('medium_a.avif')
        ->and(basename($documan->localPath('medium')))->toBe('medium_a.jpg')
        ->and(basename($documan->as('avif')->localPath('thumbnail')))->toBe('a.jpg');
});

it('takes a list of formats, and shows the first that exists', function () {
    $documan = (new Documan('testing'))->show('a.jpg');

    expect(shownName($documan->as(['avif', 'webp'])->medium()))->toBe('medium_a.avif')
        ->and(shownName($documan->as(['png', 'webp'])->medium()))->toBe('medium_a.webp')
        ->and(shownName($documan->as(['png', 'gif'])->small()))->toBe('small_a.jpg')
        ->and(shownName($documan->as(['png', 'jpg'])->medium()))->toBe('medium_a.jpg');

    config()->set('documan.copyFallback', false);

    expect(fn () => (string) (new Documan('testing'))->show('a.jpg')->as(['png', 'avif'])->small())
        ->toThrow(DocumanException::class, 'small_a.png is not stored.');
});

it('needs at least one format', function () {
    (new Documan('testing'))->show('a.jpg')->as([]);
})->throws(DocumanException::class, "as() needs a format, such as 'avif' or 'webp'.");
