<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Prompts\AgentPrompt;
use Tekkenking\Documan\Ai\Drivers\LaravelAi\DocumanAgent;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\Tests\Support\PhotoWithHiddenData;

/*
|--------------------------------------------------------------------------
| The laravel-ai driver, against the real Laravel AI SDK. laravel/ai needs
| PHP 8.3, so it is not a dev dependency: these run when it is installed
| (composer require --dev laravel/ai) and are skipped otherwise.
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    if (!interface_exists(\Laravel\Ai\Contracts\Agent::class)) {
        $this->markTestSkipped('The Laravel AI SDK (laravel/ai) is not installed.');
    }
    config()->set('documan', array_merge(require __DIR__.'/../../config/documan.php', ['disk' => 'testing']));
    config()->set('documan.ai.enabled', true);
    config()->set('documan.ai.connections.lai', ['driver' => 'laravel-ai', 'provider' => 'openai']);
    config()->set('documan.ai.default', 'lai');
    Storage::fake('testing');
});

function laiPhoto(): UploadedFile
{
    return new UploadedFile(PhotoWithHiddenData::write(PhotoWithHiddenData::jpeg()), 'p.jpg', 'image/jpeg', null, true);
}

it('describes through the Laravel AI SDK, with the image attached', function () {
    DocumanAgent::fake([['describe' => ['alt' => 'A dog', 'description' => 'A dog.', 'tags' => ['dog']]]]);

    $result = (new Documan('testing'))->upload_without_request(laiPhoto());

    expect($result['ai']['describe']['alt'])->toBe('A dog')
        ->and($result['ai']['connection'])->toBe('lai')
        ->and($result['ai']['model'])->toBe('default');
    DocumanAgent::assertPrompted(fn (AgentPrompt $prompt) => $prompt->attachments->count() === 1
        && str_contains($prompt->prompt, 'describe:')
        && $prompt->agent->instructions() !== '');
});

it('builds a schema the SDK accepts, for every task at once', function () {
    DocumanAgent::fake();   //answers generated from the converted schema

    $result = (new Documan('testing'))->onFailedCheck('report')->describe()->verifyIf('a dog')->moderate()->readable()
        ->classify(['dog', 'cat'])->extract(['name'])->find('Rex')->notExpired()
        ->ask('How many dogs?', 'number')->suggestName()->upload_without_request(laiPhoto());

    expect($result['ai'])->not->toHaveKey('error')
        ->and(array_keys($result['ai']))->toContain('describe', 'verify', 'moderate', 'readable', 'classify', 'extract', 'find', 'expiry', 'ask', 'name');
});

it('sends a PDF as a document', function () {
    DocumanAgent::fake([['find' => ['text' => 'TEMITAYO']]]);
    $pdf = UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n1 0 obj << /Type /Page >> endobj\n%%EOF");

    $result = (new Documan('testing'))->onFailedCheck('report')->find('Temitayo')->upload_without_request($pdf);

    expect($result['ai']['find']['passed'])->toBeTrue();
    DocumanAgent::assertPrompted(fn (AgentPrompt $prompt) => $prompt->attachments->first() instanceof \Laravel\Ai\Files\Base64Document);
});
