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
