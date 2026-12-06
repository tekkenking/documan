<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\Rules\DocumanFile;
use Tekkenking\Documan\Rules\FileCheck;
use Tekkenking\Documan\Rules\NotDuplicate;

/*
|--------------------------------------------------------------------------
| Every rule from Documan::, and the file-type rule
|--------------------------------------------------------------------------
*/

/** A real upload, not a fake one: fakes take their type from the name. */
function rulePdf(string $name = 'report.pdf'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'documan_rule_');
    file_put_contents($path, "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n");

    return new UploadedFile($path, $name, null, null, true);
}

function fileTypeError(mixed $file, mixed $rule): ?string
{
    return Validator::make(['file' => $file], ['file' => [$rule]])->errors()->first('file') ?: null;
}

it('gives every rule from Documan::', function () {
    expect(Documan::fileType('image'))->toBeInstanceOf(DocumanFile::class)
        ->and(Documan::notDuplicateOf([]))->toBeInstanceOf(NotDuplicate::class)
        ->and(Documan::rule())->toBeInstanceOf(FileCheck::class);
});

it('allows only the kinds of file asked for, judged by the content', function () {
    $image = UploadedFile::fake()->image('photo.jpg', 20, 20);

    expect(fileTypeError($image, Documan::fileType('image')))->toBeNull()
        ->and(fileTypeError(rulePdf(), Documan::fileType('image')))->toBe('The file must be a valid file type. Allowed types: image.')
        ->and(fileTypeError(rulePdf(), Documan::fileType('pdf', 'document')))->toBeNull()
        ->and(fileTypeError(rulePdf('renamed.jpg'), Documan::fileType('image')))->toBe('The file must be a valid file type. Allowed types: image.');
});

it('allows every kind documan supports when none is named', function () {
    expect(fileTypeError(UploadedFile::fake()->image('photo.png', 20, 20), Documan::fileType()))->toBeNull()
        ->and(fileTypeError(rulePdf(), Documan::fileType()))->toBeNull()
        ->and(fileTypeError(UploadedFile::fake()->createWithContent('x.php', '<?php echo 1;'), Documan::fileType()))->toStartWith('The file must be a valid file type.');
});

it('refuses something that is not an uploaded file', function () {
    expect(fileTypeError('just text', Documan::fileType('image')))->toBe('The file must be an uploaded file.');
});

it('still works with new DocumanFile()', function () {
    expect(fileTypeError(rulePdf(), new DocumanFile(['pdf'])))->toBeNull()
        ->and(fileTypeError(rulePdf(), new DocumanFile('image')))->toBe('The file must be a valid file type. Allowed types: image.');
});

/** The real AVIF photo the AVIF tests use. */
function ruleAvif(): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'documan_rule_avif_');
    copy(__DIR__.'/../fixtures/gps-photo.avif', $path);

    return new UploadedFile($path, 'photo.avif', null, null, true);
}

it('follows the config, so it passes only what upload() will store', function () {
    //A config published before 1.2 lists no 'avif'.
    config()->set('documan.allowedFileExtensions.image', ['jpg', 'png', 'jpeg', 'webp']);
    $gif = UploadedFile::fake()->image('photo.gif', 20, 20);

    expect(fileTypeError(ruleAvif(), Documan::fileType('image')))->toBe('The file must be a valid file type. Allowed types: image.')
        ->and(fileTypeError($gif, Documan::fileType('image')))->toBe('The file must be a valid file type. Allowed types: image.')
        ->and(fileTypeError(UploadedFile::fake()->image('photo.png', 20, 20), Documan::fileType('image')))->toBeNull();
});

it('allows only the kinds in the config when none is named', function () {
    config()->set('documan.allowedFileExtensions', ['image' => ['jpg', 'jpeg', 'png']]);

    expect(fileTypeError(rulePdf(), Documan::fileType()))->toBe('The file must be a valid file type. Allowed types: image.')
        ->and(fileTypeError(UploadedFile::fake()->image('photo.jpg', 20, 20), Documan::fileType()))->toBeNull();
});

it('lets AVIF through with the package config, and with no config at all', function () {
    expect(fileTypeError(ruleAvif(), Documan::fileType('image')))->toBeNull();

    config()->set('documan.allowedFileExtensions', null);

    expect(fileTypeError(ruleAvif(), Documan::fileType('image')))->toBeNull()
        ->and(fileTypeError(rulePdf(), Documan::fileType()))->toBeNull();
});

it('takes a list at run time in place of the config', function () {
    config()->set('documan.allowedFileExtensions.image', ['jpg', 'png', 'jpeg', 'webp']);
    $jpg = UploadedFile::fake()->image('photo.jpg', 20, 20);

    expect(fileTypeError(ruleAvif(), Documan::fileType('image')->extensions('jpg', 'avif')))->toBeNull()
        ->and(fileTypeError($jpg, Documan::fileType('image')->extensions(['png'])))->toBe('The file must be a valid file type. Allowed types: image.')
        ->and(fileTypeError(rulePdf(), Documan::fileType()->extensions('.PDF')))->toBeNull()
        ->and(fileTypeError($jpg, Documan::fileType()->extensions('pdf')))->toBe('The file must be a valid file type. Allowed types: pdf.')
        ->and(fileTypeError(rulePdf('renamed.jpg'), Documan::fileType('image')->extensions('jpg')))->toStartWith('The file must be a valid file type.');
});

it('refuses a run-time type it cannot recognise by content', function () {
    Documan::fileType()->extensions('zip');
})->throws(\Tekkenking\Documan\DocumanException::class, "documan can't recognise 'zip' files by their content. To accept them in an upload, use addExtension().");

it('lets an upload take the same run-time list', function () {
    config()->set('documan', array_merge(require __DIR__.'/../../config/documan.php', ['disk' => 'testing']));
    config()->set('documan.allowedFileExtensions.image', ['jpg', 'png', 'jpeg', 'webp']);
    \Illuminate\Support\Facades\Storage::fake('testing');

    $stored = (new Documan('testing'))->extensions('jpg', 'avif')->upload_without_request(ruleAvif());

    expect($stored['base_name'])->toEndWith('.avif')
        ->and(fn () => (new Documan('testing'))->extensions('png')->upload_without_request(UploadedFile::fake()->image('photo.jpg', 20, 20)))
        ->toThrow(\Tekkenking\Documan\DocumanException::class, "File type 'image/jpeg' is not allowed.");

    $zip = UploadedFile::fake()->createWithContent('notes.txt', 'hello');
    expect((new Documan('testing'))->addExtension(['txt'])->extensions('png')->upload_without_request($zip)['base_name'])->toEndWith('.txt');
});
