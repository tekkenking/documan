<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tekkenking\Documan\Ai\Results\AiResult;
use Tekkenking\Documan\Ai\Results\ClaimCheck;
use Tekkenking\Documan\Ai\Results\Description;
use Tekkenking\Documan\Ai\Results\RedactedArea;
use Tekkenking\Documan\Ai\Results\TokenUsage;
use Tekkenking\Documan\Ai\UploadRejected;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\DocumanSingle;
use Tekkenking\Documan\Events\FileAnalyzed;
use Tekkenking\Documan\Events\FileFailedCheck;

/*
|--------------------------------------------------------------------------
| AI answers as typed objects that still read like arrays
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    config()->set('documan', array_merge(require __DIR__.'/../../config/documan.php', ['disk' => 'testing']));
    config()->set('documan.ai.enabled', true);
    Storage::fake('testing');
    Http::preventStrayRequests();
});

function typedUpload(): UploadedFile
{
    $image = imagecreatetruecolor(400, 200);
    imagefilledrectangle($image, 0, 0, 199, 199, (int) imagecolorallocate($image, 255, 0, 0));
    $path = tempnam(sys_get_temp_dir(), 'documan_typed_').'.png';
    imagepng($image, $path);

    return new UploadedFile($path, 'card.png', 'image/png', null, true);
}

/** Every feature, answered. */
function everyAnswer(): array
{
    return [
        'describe' => ['alt' => 'A red card', 'description' => 'A red card on white.', 'tags' => ['card', 'red']],
        'verify' => ['passed' => true, 'reason' => 'It is a licence.'],
        'moderate' => ['flags' => ['weapons'], 'reason' => 'A knife in the corner.'],
        'readable' => ['passed' => false, 'problems' => ['glare'], 'reason' => 'Glare covers the name.'],
        'classify' => ['label' => 'licence'],
        'extract' => ['name' => 'TEMITAYO ADEYEMI', 'expiry date' => null],
        'find' => ['text' => 'NAME: TEMITAYO ADEYEMI'],
        'expiry' => ['date' => '2031-05-31'],
        'ask' => ['How many people?' => 1],
        'name' => ['words' => 'driving licence'],
        'redact' => ['areas' => [['kind' => 'faces', 'x' => 0.1, 'y' => 0.2, 'width' => 0.2, 'height' => 0.3]]],
    ];
}

function askForEverything(Documan $documan): Documan
{
    return $documan->onFailedCheck('report')->verifyIf('a driver licence')->moderate()->readable()
        ->classify(['licence', 'receipt'])->extract(['name', 'expiry date'])->find('Temitayo', 'Okafor')
        ->notExpired()->ask('How many people?', 'number')->suggestName()->redact(['faces']);
}

it('gives every feature as a typed property on an upload', function () {
    Documan::fakeAi(everyAnswer());

    $ai = askForEverything(new Documan('testing'))->upload_without_request(typedUpload())['ai'];

    expect($ai)->toBeInstanceOf(AiResult::class)
        ->and($ai->describe)->toBeInstanceOf(Description::class)
        ->and($ai->describe->alt)->toBe('A red card')
        ->and($ai->describe->tags)->toBe(['card', 'red'])
        ->and($ai->verify->passed)->toBeTrue()
        ->and($ai->verify->checks[0])->toBeInstanceOf(ClaimCheck::class)
        ->and($ai->verify->checks[0]->claim)->toBe('a driver licence')
        ->and($ai->moderate->safe)->toBeTrue()
        ->and($ai->moderate->flags)->toBe(['weapons'])
        ->and($ai->readable->passed)->toBeFalse()
        ->and($ai->readable->problems)->toBe(['glare'])
        ->and($ai->classify->label)->toBe('licence')
        ->and($ai->extract)->toBe(['name' => 'TEMITAYO ADEYEMI', 'expiry date' => null])
        ->and($ai->find->passed)->toBeFalse()
        ->and($ai->find->found)->toBe(['Temitayo' => true, 'Okafor' => false])
        ->and($ai->expiry->expires)->toBe('2031-05-31')
        ->and($ai->expiry->expiresOn()?->toDateString())->toBe('2031-05-31')
        ->and($ai->ask)->toBe(['How many people?' => 1])
        ->and($ai->name->suggested)->toBe('driving-licence')
        ->and($ai->redact->areas[0])->toBeInstanceOf(RedactedArea::class)
        ->and($ai->redact->areas[0]->kind)->toBe('faces')
        ->and($ai->redact->file)->toStartWith('redacted_')
        ->and($ai->focus)->toBeNull()
        ->and($ai->connection)->toBe('claude')
        ->and($ai->model)->toBe('claude-haiku-5-5')
        ->and($ai->error)->toBeNull()
        ->and($ai->queued)->toBeFalse();
});

it('still reads like the array it came from', function () {
    Documan::fakeAi(everyAnswer());

    $ai = askForEverything(new Documan('testing'))->upload_without_request(typedUpload())['ai'];

    expect($ai['describe']['alt'])->toBe($ai->describe->alt)
        ->and($ai['describe'])->toBe(['alt' => 'A red card', 'description' => 'A red card on white.', 'tags' => ['card', 'red']])
        ->and($ai->describe['alt'])->toBe('A red card')
        ->and($ai['verify']['checks'][0]['claim'])->toBe('a driver licence')
        ->and($ai->get('describe.alt'))->toBe('A red card')
        ->and($ai->get('focus.x', 0.5))->toBe(0.5)
        ->and(isset($ai['describe']))->toBeTrue()
        ->and(isset($ai['focus']))->toBeFalse()
        ->and($ai['focus'])->toBeNull()
        ->and($ai->toArray()['classify'])->toBe(['label' => 'licence'])
        ->and(json_decode((string) json_encode(['ai' => $ai]), true)['ai']['describe']['alt'])->toBe('A red card');
});

it('is read-only', function () {
    Documan::fakeAi();
    $ai = (new Documan('testing'))->describe()->upload_without_request(typedUpload())['ai'];

    $ai['describe'] = [];
})->throws(LogicException::class, 'read-only');

it('says which checks failed, without throwing in report mode', function () {
    Documan::fakeAi(everyAnswer());

    $ai = askForEverything(new Documan('testing'))->upload_without_request(typedUpload())['ai'];

    expect($ai->passed())->toBeFalse()
        ->and($ai->failedChecks())->toBe(['readable', 'find']);

    Documan::fakeAi();
    expect((new Documan('testing'))->verifyIf('a card')->upload_without_request(typedUpload())['ai']->passed())->toBeTrue()
        ->and((new Documan('testing'))->describe()->upload_without_request(typedUpload())['ai']->passed())->toBeTrue();
});

it('gives typed answers from Documan::analyze(), with the extras it adds', function () {
    Documan::fakeAi(everyAnswer() + ['focus' => ['x' => 0.25, 'y' => 0.5]]);

    $ai = Documan::analyze(typedUpload())->describe()->suggestName()->focus()->redact(['faces'])->run();

    expect($ai)->toBeInstanceOf(AiResult::class)
        ->and($ai->name->fileName)->toMatch('/^driving-licence-[a-z0-9]{6}\.png$/')
        ->and($ai->focus->x)->toBe(0.25)
        ->and($ai->focus->left)->toBe(100)
        ->and($ai->focus->top)->toBe(100)
        ->and($ai->redact->path)->toBeFile()
        ->and($ai->redact->file)->toBeNull();
    @unlink((string) $ai->redact->path);
});

it('gives typed answers for a stored file and in UploadRejected', function () {
    Documan::fakeAi(['describe' => ['alt' => 'Stored', 'description' => '', 'tags' => []]]);
    $stored = (new Documan('testing'))->withoutAi()->upload_without_request(typedUpload());

    expect((new Documan('testing'))->describe($stored['base_name'])->describe->alt)->toBe('Stored');

    Documan::fakeAi(['verify' => ['passed' => false, 'reason' => 'This is a passport.']]);
    try {
        (new Documan('testing'))->verifyIf('a driver licence')->upload_without_request(typedUpload());
        $this->fail('The upload should have been refused.');
    } catch (UploadRejected $e) {
        expect($e->result)->toBeInstanceOf(AiResult::class)
            ->and($e->result->verify->reason)->toBe('This is a passport.')
            ->and($e->check)->toBe('verify');
    }
});

it('gives typed answers in the background events', function () {
    Event::fake([FileAnalyzed::class, FileFailedCheck::class]);
    Documan::fakeAi(['describe' => ['alt' => 'Red', 'description' => '', 'tags' => []], 'moderate' => ['flags' => ['sexual'], 'reason' => 'Nudity.']]);

    (new Documan('testing'))->describe()->moderate()->onFailedCheck('report')->inBackground()->upload_without_request(typedUpload());

    Event::assertDispatched(FileAnalyzed::class, fn (FileAnalyzed $event) => $event->result->describe->alt === 'Red');
    Event::assertDispatched(FileFailedCheck::class, fn (FileFailedCheck $event) => $event->result->moderate->safe === false);
});

it('gives $result->ai when uploads return objects', function () {
    config()->set('documan.defaultReturn', 'Collection');
    Documan::fakeAi(['describe' => ['alt' => 'A red card', 'description' => '', 'tags' => []]]);

    $result = (new Documan('testing'))->describe()->upload_without_request(typedUpload());

    expect($result)->toBeInstanceOf(DocumanSingle::class)
        ->and($result->ai->describe->alt)->toBe('A red card')
        ->and($result->files->ai->describe->alt)->toBe('A red card');
});

it('survives being queued, and prices its tokens', function () {
    $ai = new AiResult(['describe' => ['alt' => 'A dog', 'description' => '', 'tags' => []], 'usage' => ['input_tokens' => 2000, 'output_tokens' => 300]]);
    $copy = unserialize(serialize($ai));

    expect($copy->describe->alt)->toBe('A dog')
        ->and($copy->usage)->toBeInstanceOf(TokenUsage::class)
        ->and($copy->usage->inputTokens)->toBe(2000)
        ->and($copy->usage->cost(0.10, 0.50))->toBe(0.00035);
});
