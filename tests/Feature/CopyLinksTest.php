<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\ImageResizer;

/*
|--------------------------------------------------------------------------
| The WebP and AVIF copies' names and links in the upload result
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    config()->set('documan', array_merge(require __DIR__.'/../../config/documan.php', ['disk' => 'testing']));
    Storage::fake('testing');
});

function copyLinksPhoto(): UploadedFile
{
    $image = imagecreatetruecolor(300, 200);
    imagefilledrectangle($image, 0, 0, 149, 199, (int) imagecolorallocate($image, 200, 40, 40));
    $path = tempnam(sys_get_temp_dir(), 'documan_copies_').'.jpg';
    imagejpeg($image, $path, 90);

    return new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true);
}

it('gives each size\'s copies and their links', function () {
    config()->set('documan.outputWebp', true);
    config()->set('documan.outputAvif', true);

    $result = (new Documan('testing'))->medium()->thumbnail()->upload_without_request(copyLinksPhoto());
    $name = pathinfo($result['base_name'], PATHINFO_FILENAME);
    $formats = array_values(array_filter(['webp', 'avif'], fn ($f) => ImageResizer::engineWrites($f)));

    expect(array_keys($result['copies']))->toBe(['medium', 'thumbnail'])
        ->and(array_keys($result['copies']['medium']))->toBe($formats)
        ->and($result['copies']['medium']['webp'])->toBe("medium_{$name}.webp")
        ->and(Storage::disk('testing')->exists($result['copies']['thumbnail']['webp']))->toBeTrue()
        ->and($result['copy_links']['medium']['webp'])->toEndWith("medium_{$name}.webp")
        ->and($result)->not->toHaveKey('copies.original');
});

it('leaves the result as it was when no copies are made', function () {
    $result = (new Documan('testing'))->medium()->upload_without_request(copyLinksPhoto());

    expect($result)->not->toHaveKey('copies')
        ->and($result)->not->toHaveKey('copy_links');
});

it('gives no copy links when links are off', function () {
    config()->set('documan.outputWebp', true);

    $result = (new Documan('testing'))->returnWithLinks(false)->medium()->upload_without_request(copyLinksPhoto());

    expect($result['copies']['medium'])->toHaveKey('webp')
        ->and($result)->not->toHaveKey('copy_links');
});

it('signs the copy links of a private file, like show()->as() does', function () {
    config()->set('documan.outputWebp', true);
    config()->set('filesystems.disks.spaces', ['driver' => 's3', 'bucket' => 'b', 'region' => 'r', 'key' => 'k', 'secret' => 's']);
    Storage::fake('spaces');
    Storage::disk('spaces')->buildTemporaryUrlsUsing(fn (string $path) => "https://signed.example.com/{$path}?signature=1");

    $result = documan('spaces')->visibility('private')->medium()->upload_without_request(copyLinksPhoto());

    expect($result['copy_links']['medium']['webp'])->toStartWith('https://signed.example.com/medium_')
        ->and($result['copy_links']['medium']['webp'])->toBe((string) documan('spaces')->visibility('private')->show($result['base_name'])->as('webp')->medium());
});

it('gives $result->copies when uploads return objects', function () {
    config()->set('documan.outputWebp', true);
    config()->set('documan.defaultReturn', 'Collection');

    $result = (new Documan('testing'))->medium()->upload_without_request(copyLinksPhoto());

    expect($result->files->copies->medium->webp)->toStartWith('medium_');
});
