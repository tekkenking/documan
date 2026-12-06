<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tekkenking\Documan\Ai\DocumanAiException;
use Tekkenking\Documan\Ai\Tasks\Verify;
use Tekkenking\Documan\Ai\UploadRejected;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\Events\FileAnalysisFailed;
use Tekkenking\Documan\Events\FileAnalyzed;
use Tekkenking\Documan\Events\FileFailedCheck;
use Tekkenking\Documan\Jobs\AnalyzeDocumanFile;

/*
|--------------------------------------------------------------------------
| Fingerprints, smart crop, readable names, ask, redact, background AI
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    config()->set('documan', array_merge(require __DIR__.'/../../config/documan.php', ['disk' => 'testing']));
    config()->set('documan.ai.enabled', true);
    config()->set('documan.ai.auto.describe', false);
    Storage::fake('testing');
    Http::preventStrayRequests();
});

/** Left half red, right half blue, as an upload. */
function halvesUpload(int $width = 800, int $height = 400): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height, (int) imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, intdiv($width, 2), 0, $width, $height, (int) imagecolorallocate($image, 0, 0, 255));
    $path = tempnam(sys_get_temp_dir(), 'documan_upload_').'.png';
    imagepng($image, $path);
    imagedestroy($image);

    return new UploadedFile($path, 'halves.png', 'image/png', null, true);
}

/** The colour of the stored image's pixel at ($x, $y), as ['red' => ..., 'green' => ..., 'blue' => ...]. */
function storedPixel(string $name, int $x, int $y): array
{
    $image = imagecreatefromstring(Storage::disk('testing')->get($name));

    //A palette PNG gives an index here, not a colour.
    return imagecolorsforindex($image, imagecolorat($image, $x, $y));
}

function storedPixelIsRed(string $name, int $x, int $y): bool
{
    $pixel = storedPixel($name, $x, $y);

    return $pixel['red'] > 200 && $pixel['blue'] < 60;
}

/*
| Fingerprints
*/

it('gives every image upload a fingerprint', function () {
    $result = (new Documan('testing'))->withoutAi()->upload_without_request(halvesUpload());

    expect($result['fingerprint'])->toMatch('/^[0-9a-f]{16}$/');
});

it('refuses a duplicate before storing it or asking the AI', function () {
    $first = (new Documan('testing'))->withoutAi()->upload_without_request(halvesUpload(800, 400));
    $ai = Documan::fakeAi();
    $before = Storage::disk('testing')->allFiles();

    expect(fn () => (new Documan('testing'))->describe()->rejectDuplicateOf([$first['fingerprint']])->upload_without_request(halvesUpload(400, 200)))
        ->toThrow(UploadRejected::class, 'This image has already been uploaded.')
        ->and(Storage::disk('testing')->allFiles())->toBe($before);
    $ai->assertNothingSent();
});

it('compares fingerprints with isDuplicate()', function () {
    $a = (new Documan('testing'))->withoutAi()->upload_without_request(halvesUpload(800, 400))['fingerprint'];
    $b = (new Documan('testing'))->withoutAi()->upload_without_request(halvesUpload(600, 300))['fingerprint'];

    expect(Documan::isDuplicate($a, $b))->toBeTrue()
        ->and(Documan::isDuplicate($a, 'ffffffffffffffff'))->toBeFalse();
});

it('leaves the fingerprint out when fingerprints are off', function () {
    config()->set('documan.fingerprints.enabled', false);

    $result = (new Documan('testing'))->withoutAi()->upload_without_request(halvesUpload());

    expect($result)->not->toHaveKey('fingerprint');
});

/*
| Smart crop
*/

it('cuts a cropping size around the point the AI picks', function (float $x, bool $red) {
    $ai = Documan::fakeAi(['focus' => ['x' => $x, 'y' => 0.5]]);

    $result = (new Documan('testing'))->sizes(['square' => ['width' => 200, 'height' => 200, 'crop' => true]])->upload_without_request(halvesUpload());

    $name = 'square_'.$result['base_name'];
    expect(getimagesizefromstring(Storage::disk('testing')->get($name))[0])->toBe(200)
        ->and(storedPixelIsRed($name, 100, 100))->toBe($red)
        ->and($result['ai']['focus'])->toBe(['x' => $x, 'y' => 0.5])
        ->and(array_keys($ai->requests()[0]['prompt']->schema['properties']))->toBe(['focus']);
})->with(['left' => [0.1, true], 'right' => [0.9, false]]);

it('crops around the centre without AI', function () {
    config()->set('documan.ai.enabled', false);

    $result = (new Documan('testing'))->sizes(['square' => ['width' => 200, 'height' => 200, 'crop' => true]])->upload_without_request(halvesUpload());

    expect(getimagesizefromstring(Storage::disk('testing')->get('square_'.$result['base_name'])))->toMatchArray([0 => 200, 1 => 200]);
});

it('asks for no focus point when no size crops', function () {
    $ai = Documan::fakeAi();

    (new Documan('testing'))->medium()->upload_without_request(halvesUpload());

    $ai->assertNothingSent();
});

/*
| Readable names
*/

it('stores the file and its sizes under the suggested name', function () {
    Documan::fakeAi(['name' => ['words' => 'Golden Retriever catching a frisbee']]);

    $result = (new Documan('testing'))->suggestName()->medium()->upload_without_request(halvesUpload());

    expect($result['base_name'])->toMatch('/^golden-retriever-catching-a-frisbee-[a-z0-9]{6}\.png$/')
        ->and(Storage::disk('testing')->exists($result['base_name']))->toBeTrue()
        ->and(Storage::disk('testing')->exists('medium_'.$result['base_name']))->toBeTrue();
});

it('keeps numbers out of a suggested name', function () {
    Documan::fakeAi(['name' => ['words' => 'licence AB123456 card']]);

    $result = (new Documan('testing'))->suggestName()->upload_without_request(halvesUpload());

    expect($result['base_name'])->toMatch('/^licence-ab-card-[a-z0-9]{6}\.png$/');
});

it('names a PDF too', function () {
    Documan::fakeAi(['name' => ['words' => 'electricity bill']]);
    $pdf = UploadedFile::fake()->createWithContent('scan.pdf', "%PDF-1.4\n1 0 obj << /Type /Page >> endobj\n%%EOF");

    $result = (new Documan('testing'))->suggestName()->upload_without_request($pdf);

    expect($result['base_name'])->toMatch('/^electricity-bill-[a-z0-9]{6}\.pdf$/');
});

/*
| ask()
*/

it('answers your own questions, with null for what the file does not show', function () {
    Documan::fakeAi(['ask' => ['How many people?' => 3, 'What is the total?' => null, 'Is it outdoors?' => true]]);

    $result = (new Documan('testing'))->ask('How many people?', 'number')->ask('What is the total?')
        ->ask('Is it outdoors?', 'boolean')->upload_without_request(halvesUpload());

    expect($result['ai']['ask'])->toBe(['How many people?' => 3, 'What is the total?' => null, 'Is it outdoors?' => true]);
});

it('refuses an unknown answer type', function () {
    (new Documan('testing'))->ask('How many?', 'integer');
})->throws(DocumanException::class, "ask() answers can be 'text', 'number', 'boolean' or 'list'");

/*
| redact()
*/

it('stores a blacked-out copy and leaves the original alone', function () {
    $ai = Documan::fakeAi(['redact' => ['areas' => [['kind' => 'card number', 'x' => 0.1, 'y' => 0.2, 'width' => 0.2, 'height' => 0.3]]]]);

    $result = (new Documan('testing'))->redact(['card number'])->upload_without_request(halvesUpload());

    $copy = $result['ai']['redact']['file'];
    expect($copy)->toBe('redacted_'.$result['base_name'])
        ->and(storedPixel($copy, 160, 140))->toMatchArray(['red' => 0, 'green' => 0, 'blue' => 0])
        ->and(storedPixelIsRed($result['base_name'], 160, 140))->toBeTrue()
        ->and(storedPixelIsRed($copy, 10, 10))->toBeTrue();
    $ai->assertSentCount(2);   //asked twice, so one missed area is less likely
});

it('deletes the blacked-out copy with the file', function () {
    Documan::fakeAi();
    $result = (new Documan('testing'))->redact(['faces'])->upload_without_request(halvesUpload());

    (new Documan('testing'))->delete($result['base_name']);

    expect(Storage::disk('testing')->allFiles())->toBe([]);
});

/*
| In the background
*/

it('stores at once and queues the AI with inBackground()', function () {
    Queue::fake();
    $ai = Documan::fakeAi();

    $result = (new Documan('testing'))->describe()->inBackground(['photo_id' => 5])->upload_without_request(halvesUpload());

    expect($result['ai'])->toBe(['queued' => true])
        ->and(Storage::disk('testing')->exists($result['base_name']))->toBeTrue();
    $ai->assertNothingSent();
    Queue::assertPushed(AnalyzeDocumanFile::class, fn (AnalyzeDocumanFile $job) => $job->baseName === $result['base_name']
        && $job->context === ['photo_id' => 5]
        && array_keys($job->tasks) === ['describe']);
});

it('fires FileAnalyzed with the answer and your context', function () {
    Event::fake([FileAnalyzed::class, FileFailedCheck::class]);
    Documan::fakeAi(['describe' => ['alt' => 'Red and blue', 'description' => '', 'tags' => []]]);

    $result = (new Documan('testing'))->describe()->inBackground(['photo_id' => 5])->upload_without_request(halvesUpload());

    Event::assertDispatched(FileAnalyzed::class, fn (FileAnalyzed $event) => $event->baseName === $result['base_name']
        && $event->result['describe']['alt'] === 'Red and blue'
        && $event->context === ['photo_id' => 5]);
    Event::assertNotDispatched(FileFailedCheck::class);
});

it('fires FileFailedCheck for a check that only reports', function () {
    Event::fake([FileAnalyzed::class, FileFailedCheck::class]);
    Documan::fakeAi(['moderate' => ['flags' => ['violence'], 'reason' => 'Blood.']]);

    (new Documan('testing'))->moderate()->onFailedCheck('report')->inBackground()->upload_without_request(halvesUpload());

    Event::assertDispatched(FileFailedCheck::class, fn (FileFailedCheck $event) => $event->check === 'moderate'
        && $event->message === 'This file was not accepted because it may contain unsuitable content.');
});

it('refuses to put a check that refuses uploads in the background', function () {
    (new Documan('testing'))->verifyIf('a receipt')->inBackground()->upload_without_request(halvesUpload());
})->throws(DocumanException::class, "can't run in the background");

it('keeps a refusing check in the foreground when ai.background is on', function () {
    config()->set('documan.ai.background', true);
    Queue::fake();
    Documan::fakeAi(['verify' => ['passed' => false, 'reason' => 'Not a receipt.']]);

    expect(fn () => (new Documan('testing'))->verifyIf('a receipt')->upload_without_request(halvesUpload()))
        ->toThrow(UploadRejected::class, 'Not a receipt.');
    Queue::assertNothingPushed();
});

it('queues automatic features when ai.background is on', function () {
    config()->set('documan.ai.background', true);
    config()->set('documan.ai.auto.describe', true);
    Queue::fake();

    $result = (new Documan('testing'))->upload_without_request(halvesUpload());

    expect($result['ai'])->toBe(['queued' => true]);
    Queue::assertPushed(AnalyzeDocumanFile::class);
});

it('cuts the cropped sizes again once a background answer arrives', function () {
    Documan::fakeAi(['focus' => ['x' => 0.9, 'y' => 0.5]]);

    $result = (new Documan('testing'))->sizes(['square' => ['width' => 200, 'height' => 200, 'crop' => true]])
        ->inBackground()->upload_without_request(halvesUpload());

    expect(storedPixelIsRed('square_'.$result['base_name'], 100, 100))->toBeFalse();
});

it('fires FileAnalysisFailed when every try has failed', function () {
    Event::fake([FileAnalysisFailed::class]);
    $job = new AnalyzeDocumanFile('testing', 'x.png', ['verify' => new Verify(['a receipt'])], context: ['photo_id' => 5]);

    $job->failed(new DocumanAiException('the provider is down'));

    Event::assertDispatched(FileAnalysisFailed::class, fn (FileAnalysisFailed $event) => $event->error === 'the provider is down'
        && $event->context === ['photo_id' => 5]);
});

it('can be put on a real queue', function () {
    $job = new AnalyzeDocumanFile('testing', 'x.png', ['verify' => new Verify(['a receipt'])], 'gpt', 'gpt-6-luna', ['square_x.png' => ['width' => 10, 'height' => 10, 'crop' => true]]);

    $copy = unserialize(serialize($job));

    expect($copy->tasks['verify'])->toBeInstanceOf(Verify::class)
        ->and($copy->cropSizes)->toBe($job->cropSizes);
});

it('crops and blacks out with GD as well as Imagick', function () {
    $source = halvesUpload()->getRealPath();
    $useGd = function (object $engine) {
        (fn () => $this->useImagick = false)->call($engine);

        return $engine;
    };

    $useGd((new \Tekkenking\Documan\ImageResizer('testing'))->cropAround(0.1, 0.5))
        ->resizeAndPreserveExif($source, 'gd_square.png', 200, 200);
    $useGd(new \Tekkenking\Documan\Ai\Redactor('testing'))
        ->store($source, 'gd_redacted.png', [['x' => 0.1, 'y' => 0.2, 'width' => 0.2, 'height' => 0.3]]);

    expect(getimagesizefromstring(Storage::disk('testing')->get('gd_square.png')))->toMatchArray([0 => 200, 1 => 200])
        ->and(storedPixelIsRed('gd_square.png', 100, 100))->toBeTrue()
        ->and(storedPixel('gd_redacted.png', 160, 140))->toMatchArray(['red' => 0, 'green' => 0, 'blue' => 0])
        ->and(storedPixelIsRed('gd_redacted.png', 10, 10))->toBeTrue();
});
