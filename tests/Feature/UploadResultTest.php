<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tekkenking\Documan\Ai\Results\AiResult;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\DocumanCast;
use Tekkenking\Documan\UploadResult;

/*
|--------------------------------------------------------------------------
| 'defaultReturn' => 'object': a typed UploadResult that reads like the array
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    config()->set('documan', array_merge(require __DIR__.'/../../config/documan.php', ['disk' => 'testing']));
    config()->set('documan.defaultReturn', 'object');
    Storage::fake('testing');
});

function resultPhoto(string $name = 'photo.jpg'): UploadedFile
{
    $image = imagecreatetruecolor(300, 200);
    imagefilledrectangle($image, 0, 0, 149, 199, (int) imagecolorallocate($image, 200, 40, 40));
    $path = tempnam(sys_get_temp_dir(), 'documan_result_').'.jpg';
    imagejpeg($image, $path, 90);

    return new UploadedFile($path, $name, 'image/jpeg', null, true);
}

it('gives an image upload as typed properties', function () {
    config()->set('documan.outputWebp', true);

    $result = (new Documan('testing'))->medium()->upload_without_request(resultPhoto());
    $name = pathinfo($result->baseName, PATHINFO_FILENAME);

    expect($result)->toBeInstanceOf(UploadResult::class)
        ->and($result->fileType)->toBe('image')
        ->and($result->baseName)->toEndWith('.jpg')
        ->and($result->variations)->toBe(['original' => $result->baseName, 'medium' => "medium_{$name}.jpg"])
        ->and($result->link('medium'))->toEndWith("medium_{$name}.jpg")
        ->and($result->link())->toEndWith($result->baseName)
        ->and($result->link('huge'))->toBeNull()
        ->and($result->copies)->toBe(['medium' => ['webp' => "medium_{$name}.webp"]])
        ->and($result->copyLink('medium', 'WEBP'))->toEndWith("medium_{$name}.webp")
        ->and($result->copyLink('medium', 'avif'))->toBeNull()
        ->and($result->fingerprint)->toMatch('/^[0-9a-f]{16}$/')
        ->and($result->ai)->toBeNull()
        ->and($result->paths)->toBe([]);
});

it('still reads like the array the other modes give', function () {
    $result = (new Documan('testing'))->medium()->upload_without_request(resultPhoto());

    expect($result['base_name'])->toBe($result->baseName)
        ->and($result['variations']['medium'])->toBe($result->variations['medium'])
        ->and(isset($result['links']))->toBeTrue()
        ->and(isset($result['copies']))->toBeFalse()
        ->and($result->get('links.medium'))->toBe($result->link('medium'))
        ->and(array_keys($result->toArray()))->toBe(['fileType', 'base_name', 'variations', 'links', 'fingerprint'])
        ->and(json_decode((string) json_encode($result), true)['base_name'])->toBe($result->baseName);
});

it('is read-only', function () {
    $result = (new Documan('testing'))->upload_without_request(resultPhoto());

    $result['base_name'] = 'other.jpg';
})->throws(LogicException::class, 'read-only');

it('gives a document its one link and path', function () {
    $pdf = UploadedFile::fake()->createWithContent('report.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

    $result = (new Documan('testing'))->returnWithPaths()->upload_without_request($pdf);

    expect($result->fileType)->toBe('pdf')
        ->and($result->variations)->toBe([])
        ->and($result->link())->toEndWith($result->baseName)
        ->and($result->paths)->toHaveKey('original')
        ->and($result->path())->toBe($result['path'])
        ->and($result->fingerprint)->toBeNull()
        ->and($result['link'])->toBe($result->link());
});

it('gives a list of results for several files, and for move()', function () {
    $results = (new Documan('testing'))->medium()->upload_without_request([resultPhoto('a.jpg'), resultPhoto('b.jpg')]);

    expect($results)->toBeArray()->toHaveCount(2)
        ->and($results[0])->toBeInstanceOf(UploadResult::class)
        ->and($results[1]->baseName)->not->toBe($results[0]->baseName);

    config()->set('filesystems.disks.other', ['driver' => 'local', 'root' => sys_get_temp_dir().'/documan_move_'.getmypid()]);
    Storage::fake('other');
    $moved = (new Documan('other'))->thumbnail()->move($results[0]->baseName, 'testing');

    expect($moved)->toBeInstanceOf(UploadResult::class)
        ->and($moved->variations)->toHaveKey('thumbnail');
});

it('carries the typed AI answer', function () {
    config()->set('documan.ai.enabled', true);
    Documan::fakeAi(['describe' => ['alt' => 'A red square', 'description' => '', 'tags' => []]]);

    $result = (new Documan('testing'))->describe()->upload_without_request(resultPhoto());

    expect($result->ai)->toBeInstanceOf(AiResult::class)
        ->and($result->ai->describe->alt)->toBe('A red square')
        ->and($result['ai']->describe->alt)->toBe('A red square');
});

it('lets the model cast store the file name', function () {
    $stored = (new DocumanCast('testing:medium'))->set(new stdClass(), 'avatar', resultPhoto(), []);

    expect($stored)->toBeString()->toEndWith('.jpg')
        ->and(Storage::disk('testing')->exists('medium_'.$stored))->toBeTrue();
});

it('leaves the array mode as it was', function () {
    config()->set('documan.defaultReturn', 'array');

    expect((new Documan('testing'))->upload_without_request(resultPhoto()))->toBeArray();
});
