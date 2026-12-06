<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tekkenking\Documan\Ai\AiPrompt;
use Tekkenking\Documan\Ai\UploadRejected;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\Tests\Support\PhotoWithHiddenData;

/*
|--------------------------------------------------------------------------
| Reading text: extract, find, notExpired, and PDFs
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    config()->set('documan', array_merge(require __DIR__.'/../../config/documan.php', ['disk' => 'testing']));
    config()->set('documan.ai.enabled', true);
    config()->set('documan.ai.auto.describe', false);
    Storage::fake('testing');
    Http::preventStrayRequests();
});

function licencePhoto(): UploadedFile
{
    return new UploadedFile(PhotoWithHiddenData::write(PhotoWithHiddenData::jpeg()), 'licence.jpg', 'image/jpeg', null, true);
}

function licencePdf(int $pages = 1): UploadedFile
{
    return UploadedFile::fake()->createWithContent('licence.pdf', "%PDF-1.4\n".str_repeat("1 0 obj << /Type /Page >> endobj\n", $pages).'%%EOF');
}

/** The exception an upload threw, so its details can be checked. */
function refusalOf(callable $upload): UploadRejected
{
    try {
        $upload();
    } catch (UploadRejected $e) {
        return $e;
    }

    throw new RuntimeException('The upload was not refused.');
}

const LICENCE_TEXT = "DRIVER LICENCE\nNAME: TEMITAYO ADÉYẸMÍ\nLICENCE NO: AB 123456\nEXPIRES: 31/05/2029";

it('reads the fields asked for, by name', function () {
    $ai = Documan::fakeAi(['extract' => ['name' => 'TEMITAYO ADEYEMI', 'licence number' => 'AB123456']]);

    $result = (new Documan('testing'))->extract(['name', 'licence number', 'blood group'])->upload_without_request(licencePhoto());

    expect($result['ai']['extract'])->toBe(['name' => 'TEMITAYO ADEYEMI', 'licence number' => 'AB123456', 'blood group' => null])
        ->and($ai->requests()[0]['prompt']->schema['properties']['extract']['properties']['f2'])->toBe(['type' => 'string', 'description' => 'licence number']);
});

it('reads all the text when no fields are named', function () {
    Documan::fakeAi(['extract' => ['text' => LICENCE_TEXT]]);

    $result = (new Documan('testing'))->extract()->upload_without_request(licencePhoto());

    expect($result['ai']['extract'])->toBe(['text' => LICENCE_TEXT]);
});

it('finds a name whatever its capitals and accents, and keeps the text out of the result', function () {
    Documan::fakeAi(['find' => ['text' => LICENCE_TEXT]]);

    $result = (new Documan('testing'))->find('Temitayo', 'Adeyemi')->upload_without_request(licencePhoto());

    expect($result['ai']['find'])->toBe(['passed' => true, 'found' => ['Temitayo' => true, 'Adeyemi' => true]])
        ->and(Storage::disk('testing')->exists($result['base_name']))->toBeTrue();
});

it('never tells the model what it is looking for', function () {
    $ai = Documan::fakeAi(['find' => ['text' => LICENCE_TEXT]]);

    (new Documan('testing'))->find('Temitayo')->upload_without_request(licencePhoto());
    $prompt = $ai->requests()[0]['prompt'];

    expect($prompt->instructions.json_encode($prompt->schema).$prompt->system)->not->toContain('Temitayo');
});

it('refuses a file without the text, without saying what was looked for', function () {
    Documan::fakeAi(['find' => ['text' => LICENCE_TEXT]]);

    $e = refusalOf(fn () => (new Documan('testing'))->find('Temitayo', 'AB999999')->upload_without_request(licencePhoto()));

    expect($e->getMessage())->toBe("This file was not accepted: the details on it don't match the ones we have.")
        ->and($e->getMessage())->not->toContain('AB999999')
        ->and($e->result['find']['found'])->toBe(['Temitayo' => true, 'AB999999' => false])
        ->and(Storage::disk('testing')->allFiles())->toBe([]);
});

it('matches an ID number however it is spaced', function () {
    Documan::fakeAi(['find' => ['text' => LICENCE_TEXT]]);

    $result = (new Documan('testing'))->find('AB123456')->upload_without_request(licencePhoto());

    expect($result['ai']['find']['passed'])->toBeTrue();
});

it('allows one misread letter with find() but not with findExact()', function () {
    Documan::fakeAi(['find' => ['text' => 'NAME: TEMITAYO ADEYEMl']]);

    $loose = (new Documan('testing'))->find('Adeyemi')->upload_without_request(licencePhoto());
    expect($loose['ai']['find']['passed'])->toBeTrue();

    expect(fn () => (new Documan('testing'))->findExact('Adeyemi')->upload_without_request(licencePhoto()))
        ->toThrow(UploadRejected::class);
});

it('accepts a document that has not expired', function () {
    Documan::fakeAi(['expiry' => ['date' => now()->addMonth()->format('Y-m-d')]]);

    $result = (new Documan('testing'))->notExpired()->upload_without_request(licencePhoto());

    expect($result['ai']['expiry'])->toBe(['passed' => true, 'expires' => now()->addMonth()->format('Y-m-d')]);
});

it('refuses an expired document, one expiring too soon, and one with no date', function (string $date, int $minDays, string $message) {
    Documan::fakeAi(['expiry' => ['date' => $date]]);

    $e = refusalOf(fn () => (new Documan('testing'))->notExpired($minDays)->upload_without_request(licencePhoto()));

    expect($e->getMessage())->toBe($message)->and($e->check)->toBe('expiry');
})->with([
    'expired' => ['2020-01-31', 0, 'This file was not accepted: it expired on 2020-01-31.'],
    'too soon' => [fn () => now()->addDays(5)->format('Y-m-d'), 30, 'This file was not accepted: it expires on '.now()->addDays(5)->format('Y-m-d').', which is too soon.'],
    'no date' => ['', 0, 'This file was not accepted: no expiry date could be found on it.'],
    'not a date' => ['31/05/2029', 0, 'This file was not accepted: no expiry date could be found on it.'],
]);

it('accepts a document expiring today', function () {
    Documan::fakeAi(['expiry' => ['date' => now()->format('Y-m-d')]]);

    $result = (new Documan('testing'))->notExpired()->upload_without_request(licencePhoto());

    expect($result['ai']['expiry']['passed'])->toBeTrue();
});

it('passes find and notExpired with the fake when no answer is given', function () {
    Documan::fakeAi();

    $result = (new Documan('testing'))->find('Temitayo')->notExpired()->upload_without_request(licencePhoto());

    expect($result['ai']['find']['passed'])->toBeTrue()
        ->and($result['ai']['expiry']['passed'])->toBeTrue();
});

/*
| PDFs
*/

it('sends a PDF as it is when a feature is asked for', function () {
    $ai = Documan::fakeAi(['find' => ['text' => LICENCE_TEXT]]);

    $result = (new Documan('testing'))->find('Temitayo')->upload_without_request(licencePdf());
    $prompt = $ai->requests()[0]['prompt'];

    expect($prompt->mediaType)->toBe(AiPrompt::PDF)
        ->and($prompt->image)->toStartWith('%PDF-')
        ->and($result['ai']['find']['passed'])->toBeTrue()
        ->and(Storage::disk('testing')->exists($result['base_name']))->toBeTrue();
});

it('sends no PDF when only automatic features are on', function () {
    config()->set('documan.ai.auto.describe', true);
    $ai = Documan::fakeAi();

    $result = (new Documan('testing'))->upload_without_request(licencePdf());

    expect($result)->not->toHaveKey('ai');
    $ai->assertNothingSent();
});

it('refuses a PDF with too many pages to check', function () {
    config()->set('documan.ai.pdf.max_pages', 3);
    $ai = Documan::fakeAi();

    $e = refusalOf(fn () => (new Documan('testing'))->find('Temitayo')->upload_without_request(licencePdf(4)));

    expect($e->getMessage())->toBe('This PDF is too long to check. Please upload at most 3 pages.');
    $ai->assertNothingSent();
});

it('stores a long PDF with the reason when only reading was asked for', function () {
    config()->set('documan.ai.pdf.max_pages', 3);
    Documan::fakeAi();

    $result = (new Documan('testing'))->extract()->upload_without_request(licencePdf(4));

    expect($result['ai'])->toBe(['error' => 'This PDF is too long to check. Please upload at most 3 pages.']);
});

it('sends a PDF to GPT as a file', function () {
    config()->set('documan.ai.default', 'gpt');
    config()->set('documan.ai.connections.gpt.api_key', 'test-key');
    $answer = json_encode(['find' => ['text' => LICENCE_TEXT]]);
    Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'output' => [
        ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $answer]]],
    ]])]);

    $result = (new Documan('testing'))->find('Temitayo')->upload_without_request(licencePdf());

    expect($result['ai']['find']['passed'])->toBeTrue();
    Http::assertSent(fn (HttpRequest $request) => $request['input'][0]['content'][1]['type'] === 'input_file'
        && $request['input'][0]['content'][1]['filename'] === 'document.pdf'
        && str_starts_with($request['input'][0]['content'][1]['file_data'], 'data:application/pdf;base64,'));
});

/*
| The rule
*/

it('checks a PDF in validation with find and notExpired', function () {
    Documan::fakeAi(['find' => ['text' => LICENCE_TEXT], 'expiry' => ['date' => '2020-01-31']]);

    $validator = Validator::make(['licence' => licencePdf()], [
        'licence' => [Documan::rule()->find('Temitayo')->notExpired()],
    ]);

    expect($validator->errors()->first('licence'))->toBe('This file was not accepted: it expired on 2020-01-31.');
});

it('gives the page limit as the validation error for a long PDF', function () {
    config()->set('documan.ai.pdf.max_pages', 3);
    Documan::fakeAi();

    $validator = Validator::make(['licence' => licencePdf(4)], ['licence' => [Documan::rule()->find('Temitayo')]]);

    expect($validator->errors()->first('licence'))->toBe('This PDF is too long to check. Please upload at most 3 pages.');
});

it('sends a larger copy when text must be read', function () {
    config()->set('documan.ai.auto.describe', true);
    $ai = Documan::fakeAi();

    (new Documan('testing'))->upload_without_request(UploadedFile::fake()->image('scan.jpg', 1200, 600));
    (new Documan('testing'))->find('Temitayo')->upload_without_request(UploadedFile::fake()->image('scan.jpg', 1200, 600));

    $widths = array_map(fn (array $request) => getimagesizefromstring($request['prompt']->image)[0], $ai->requests());
    expect($widths)->toBe([800, 1200]);
});
