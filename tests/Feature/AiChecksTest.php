<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tekkenking\Documan\Ai\DocumanAiException;
use Tekkenking\Documan\Ai\UploadRejected;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\Tests\Support\PhotoWithHiddenData;

/*
|--------------------------------------------------------------------------
| Yes-or-no checks: verifyIf, moderate, readable, classify, and the rule
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    config()->set('documan', array_merge(require __DIR__.'/../../config/documan.php', ['disk' => 'testing']));
    config()->set('documan.ai.enabled', true);
    config()->set('documan.ai.auto.describe', false);
    Storage::fake('testing');
    Http::preventStrayRequests();
});

function checkedPhoto(): UploadedFile
{
    return new UploadedFile(PhotoWithHiddenData::write(PhotoWithHiddenData::jpeg()), 'id.jpg', 'image/jpeg', null, true);
}

/** The exception an upload threw, so its details can be checked. */
function rejectionOf(callable $upload): UploadRejected
{
    try {
        $upload();
    } catch (UploadRejected $e) {
        return $e;
    }

    throw new RuntimeException('The upload was not rejected.');
}

it('stores an image that passes verifyIf and reports the check', function () {
    Documan::fakeAi(['verify' => ['passed' => true, 'reason' => 'This is a driver licence.']]);

    $result = (new Documan('testing'))->verifyIf('a driver licence')->upload_without_request(checkedPhoto());

    expect($result['ai']['verify'])->toBe([
        'passed' => true,
        'reason' => 'This is a driver licence.',
        'checks' => [['claim' => 'a driver licence', 'passed' => true, 'reason' => 'This is a driver licence.']],
    ])->and(Storage::disk('testing')->exists($result['base_name']))->toBeTrue();
});

it('rejects an image that fails verifyIf and stores nothing', function () {
    Documan::fakeAi(['verify' => ['passed' => false, 'reason' => 'This is a passport, not a driver licence.']]);

    $e = rejectionOf(fn () => (new Documan('testing'))->verifyIf('a driver licence')->upload_without_request(checkedPhoto()));

    expect($e->getMessage())->toBe('This file was not accepted: This is a passport, not a driver licence.')
        ->and($e->check)->toBe('verify')
        ->and($e->result['verify']['passed'])->toBeFalse()
        ->and($e->render()->getStatusCode())->toBe(422)
        ->and(Storage::disk('testing')->allFiles())->toBe([]);
});

it("stores a failing image and reports it with onFailedCheck('report')", function () {
    Documan::fakeAi(['verify' => ['passed' => false, 'reason' => 'This is a passport.']]);

    $result = (new Documan('testing'))->verifyIf('a driver licence')->onFailedCheck('report')->upload_without_request(checkedPhoto());

    expect($result['ai']['verify']['passed'])->toBeFalse()
        ->and(Storage::disk('testing')->exists($result['base_name']))->toBeTrue();
});

it('reports instead of rejecting when the config says so', function () {
    config()->set('documan.ai.on_failed_check', 'report');
    Documan::fakeAi(['readable' => ['passed' => false, 'problems' => ['blurry'], 'reason' => 'It is blurry.']]);

    $result = (new Documan('testing'))->readable()->upload_without_request(checkedPhoto());

    expect($result['ai']['readable'])->toBe(['passed' => false, 'problems' => ['blurry'], 'reason' => 'It is blurry.']);
});

it('asks every claim and fails on the first one that is false', function () {
    $ai = Documan::fakeAi(['verify' => [
        'c1' => ['passed' => true, 'reason' => 'It is a licence.'],
        'c2' => ['passed' => false, 'reason' => 'The bottom edge is cut off.'],
    ]]);

    $e = rejectionOf(fn () => (new Documan('testing'))
        ->verifyIf('a driver licence')->verifyIf('the whole card is visible')
        ->upload_without_request(checkedPhoto()));

    $prompt = $ai->requests()[0]['prompt'];
    expect($e->getMessage())->toBe('This file was not accepted: The bottom edge is cut off.')
        ->and(array_keys($prompt->schema['properties']['verify']['properties']))->toBe(['c1', 'c2'])
        ->and($prompt->instructions)->toContain('c1: "a driver licence"')
        ->and($prompt->instructions)->toContain('c2: "the whole card is visible"');
});

it('sends describe and every check in one request', function () {
    $ai = Documan::fakeAi();

    $result = (new Documan('testing'))->describe()->verifyIf('a receipt')->moderate()->readable()
        ->classify(['receipt', 'invoice', 'other'])->upload_without_request(checkedPhoto());

    $ai->assertSentCount(1);
    expect(array_keys($ai->requests()[0]['prompt']->schema['properties']))->toBe(['describe', 'verify', 'moderate', 'readable', 'classify'])
        ->and($result['ai']['classify'])->toBe(['label' => 'receipt'])
        ->and($result['ai']['moderate'])->toBe(['safe' => true, 'flags' => [], 'reason' => '']);
});

it('rejects content in the blocked list with a plain message', function () {
    Documan::fakeAi(['moderate' => ['flags' => ['violence'], 'reason' => 'Shows a bloody injury.']]);

    $e = rejectionOf(fn () => (new Documan('testing'))->moderate()->upload_without_request(checkedPhoto()));

    expect($e->getMessage())->toBe('This file was not accepted because it may contain unsuitable content.')
        ->and($e->result['moderate']['flags'])->toBe(['violence']);
});

it('only reports flags outside the blocked list, and takes a list of its own', function () {
    Documan::fakeAi(['moderate' => ['flags' => ['weapons'], 'reason' => 'A kitchen knife.']]);

    $result = (new Documan('testing'))->moderate()->upload_without_request(checkedPhoto());
    expect($result['ai']['moderate'])->toBe(['safe' => true, 'flags' => ['weapons'], 'reason' => 'A kitchen knife.']);

    expect(fn () => (new Documan('testing'))->moderate(['weapons'])->upload_without_request(checkedPhoto()))
        ->toThrow(UploadRejected::class);
});

it('refuses an unknown moderation category', function () {
    (new Documan('testing'))->moderate(['rude']);
})->throws(DocumanException::class, 'Unknown moderation categories: rude');

it('moderates every upload when auto moderate is on', function () {
    config()->set('documan.ai.auto.moderate', true);
    $ai = Documan::fakeAi(['moderate' => ['flags' => ['sexual'], 'reason' => '']]);

    expect(fn () => (new Documan('testing'))->upload_without_request(checkedPhoto()))->toThrow(UploadRejected::class);
    expect(array_keys($ai->requests()[0]['prompt']->schema['properties']))->toBe(['moderate']);
});

it('rejects an unclear image with the reason', function () {
    Documan::fakeAi(['readable' => ['passed' => false, 'problems' => ['glare'], 'reason' => 'Glare covers the name. Please retake it away from the light.']]);

    $e = rejectionOf(fn () => (new Documan('testing'))->readable()->upload_without_request(checkedPhoto()));

    expect($e->getMessage())->toBe('This file was not accepted: Glare covers the name. Please retake it away from the light.');
});

it('gives no label when the answer is not one of the labels', function () {
    Documan::fakeAi(['classify' => ['label' => 'selfie']]);

    $result = (new Documan('testing'))->classify(['receipt', 'invoice'])->upload_without_request(checkedPhoto());

    expect($result['ai']['classify'])->toBe(['label' => null]);
});

it('never accepts an image unchecked when the AI is down', function () {
    Documan::fakeAi()->failWith(new DocumanAiException('the provider is down'));

    $e = rejectionOf(fn () => (new Documan('testing'))->verifyIf('a driver licence')->upload_without_request(checkedPhoto()));

    expect($e->getMessage())->toBe('This file could not be checked right now. Please try again.')
        ->and(Storage::disk('testing')->allFiles())->toBe([]);
});

it("stores the image with the error when the AI is down and checks only report", function () {
    Documan::fakeAi()->failWith(new DocumanAiException('the provider is down'));

    $result = (new Documan('testing'))->verifyIf('a driver licence')->onFailedCheck('report')->upload_without_request(checkedPhoto());

    expect($result['ai']->error)->toBe('the provider is down');
});

it("throws the AI's own error when on_failure is 'throw'", function () {
    config()->set('documan.ai.on_failure', 'throw');
    Documan::fakeAi()->failWith(new DocumanAiException('the provider is down'));

    (new Documan('testing'))->verifyIf('a driver licence')->upload_without_request(checkedPhoto());
})->throws(DocumanAiException::class, 'the provider is down');

it('refuses a file that is neither an image nor a PDF when a check was asked for', function () {
    $ai = Documan::fakeAi();
    $csv = UploadedFile::fake()->createWithContent('licence.csv', "name,number\nTemitayo,AB123456\n");

    expect(fn () => (new Documan('testing'))->verifyIf('a driver licence')->upload_without_request($csv))
        ->toThrow(UploadRejected::class, 'Only images and PDFs can be checked here.');
    $ai->assertNothingSent();
});

it('still stores documents while auto moderate is on', function () {
    config()->set('documan.ai.auto.moderate', true);
    Documan::fakeAi();
    $pdf = UploadedFile::fake()->createWithContent('notes.pdf', "%PDF-1.4\n%%EOF");

    $result = (new Documan('testing'))->upload_without_request($pdf);

    expect(Storage::disk('testing')->exists($result['base_name']))->toBeTrue();
});

it('reports checks on a stored file without rejecting it', function () {
    $stored = (new Documan('testing'))->upload_without_request(checkedPhoto());
    Documan::fakeAi(['verify' => ['passed' => false, 'reason' => 'This is a passport.']]);

    $result = (new Documan('testing'))->verifyIf('a driver licence')->analyzeStored($stored['base_name']);

    expect($result['verify']['passed'])->toBeFalse()
        ->and(Storage::disk('testing')->exists($stored['base_name']))->toBeTrue();
});

it('refuses checks while AI is off', function () {
    config()->set('documan.ai.enabled', false);

    (new Documan('testing'))->verifyIf('a driver licence');
})->throws(DocumanException::class, 'AI features are off');

/*
| The validation rule
*/

it('passes validation when the image passes the checks', function () {
    Documan::fakeAi();

    $validator = Validator::make(['licence' => checkedPhoto()], ['licence' => [Documan::rule()->verifyIf('a driver licence')->readable()]]);

    expect($validator->passes())->toBeTrue();
});

it('fails validation with the reason when a check fails', function () {
    Documan::fakeAi(['verify' => ['passed' => false, 'reason' => 'This is a passport, not a driver licence.']]);

    $validator = Validator::make(['licence' => checkedPhoto()], ['licence' => [Documan::rule()->verifyIf('a driver licence')]]);

    expect($validator->errors()->first('licence'))->toBe('This file was not accepted: This is a passport, not a driver licence.');
});

it('fails validation for a file that is neither an image nor a PDF, without asking the AI', function () {
    $ai = Documan::fakeAi();
    $csv = UploadedFile::fake()->createWithContent('licence.csv', "name,number\nTemitayo,AB123456\n");

    $validator = Validator::make(['licence' => $csv], ['licence' => [Documan::rule()->verifyIf('a driver licence')]]);

    expect($validator->errors()->first('licence'))->toBe('The licence must be an image or a PDF.');
    $ai->assertNothingSent();
});

it('fails validation when the AI is down', function () {
    Documan::fakeAi()->failWith(new DocumanAiException('the provider is down'));

    $validator = Validator::make(['licence' => checkedPhoto()], ['licence' => [Documan::rule()->moderate()]]);

    expect($validator->errors()->first('licence'))->toBe('The licence could not be checked right now. Please try again.');
});

it('refuses a rule with no checks', function () {
    Documan::fakeAi();

    Validator::make(['licence' => checkedPhoto()], ['licence' => [Documan::rule()]])->passes();
})->throws(DocumanException::class, 'Add a check to the rule');

/** A grey gradient: an image that is not checkedPhoto(). */
function otherPhoto(): UploadedFile
{
    $gradient = imagecreatetruecolor(300, 300);
    for ($x = 0; $x < 300; $x++) {
        imageline($gradient, $x, 0, $x, 299, (int) imagecolorallocate($gradient, (int) ($x * 0.85), (int) ($x * 0.85), (int) ($x * 0.85)));
    }
    $path = tempnam(sys_get_temp_dir(), 'documan_other_').'.png';
    imagepng($gradient, $path);

    return new UploadedFile($path, 'other.png', 'image/png', null, true);
}

it('refuses a copy in the rule before asking the AI', function () {
    $ai = Documan::fakeAi();
    $known = [Documan::fingerprint(checkedPhoto())];

    $validator = Validator::make(['licence' => checkedPhoto()], ['licence' => [Documan::rule()->verifyIf('a driver licence')->notDuplicateOf($known)]]);

    expect($validator->errors()->first('licence'))->toBe('This image has already been uploaded.');
    $ai->assertNothingSent();
});

it('goes on to the AI checks when the image is new', function () {
    $ai = Documan::fakeAi(['verify' => ['passed' => false, 'reason' => 'This is a passport.']]);
    $known = [Documan::fingerprint(otherPhoto())];

    $validator = Validator::make(['licence' => checkedPhoto()], ['licence' => [Documan::rule()->notDuplicateOf($known)->verifyIf('a driver licence')]]);

    expect($validator->errors()->first('licence'))->toBe('This file was not accepted: This is a passport.');
    $ai->assertSentCount(1);
});

it('checks duplicates alone with AI off', function () {
    config()->set('documan.ai.enabled', false);
    $ai = Documan::fakeAi();
    $known = [Documan::fingerprint(checkedPhoto())];
    $rule = fn () => ['licence' => [Documan::rule()->notDuplicateOf($known)]];
    $csv = UploadedFile::fake()->createWithContent('licence.csv', "a,b\n");

    expect(Validator::make(['licence' => checkedPhoto()], $rule())->errors()->first('licence'))->toBe('This image has already been uploaded.')
        ->and(Validator::make(['licence' => otherPhoto()], $rule())->passes())->toBeTrue()
        ->and(Validator::make(['licence' => $csv], $rule())->passes())->toBeTrue()
        ->and(Validator::make(['licence' => checkedPhoto()], ['licence' => [Documan::rule()->notDuplicateOf([])]])->passes())->toBeTrue();
    $ai->assertNothingSent();
});

it('adds up the fingerprints from each notDuplicateOf()', function () {
    Documan::fakeAi();
    $rule = Documan::rule()->notDuplicateOf([Documan::fingerprint(otherPhoto())])->notDuplicateOf(collect([Documan::fingerprint(checkedPhoto())]));

    expect(Validator::make(['licence' => checkedPhoto()], ['licence' => [$rule]])->fails())->toBeTrue();
});
