<?php

declare(strict_types=1);

use Tekkenking\Documan\Ai\Tasks\Classify;
use Tekkenking\Documan\Ai\Tasks\Describe;
use Tekkenking\Documan\Ai\Tasks\Moderate;
use Tekkenking\Documan\Ai\Tasks\Readable;
use Tekkenking\Documan\Ai\Tasks\Verify;
use Tekkenking\Documan\DocumanException;

/*
|--------------------------------------------------------------------------
| What each AI task makes of the model's answer
|--------------------------------------------------------------------------
*/

it('fails a verify claim that got no clear yes', function (array $answer) {
    $result = (new Verify(['a driver licence']))->result($answer);

    expect($result['passed'])->toBeFalse()
        ->and($result['reason'])->not->toBe('');
})->with([
    'no answer' => [[]],
    'the string true' => [['c1' => ['passed' => 'true', 'reason' => 'Yes']]],
    'a missing claim' => [['c2' => ['passed' => true, 'reason' => 'Yes']]],
]);

it('quotes the claims safely in the instructions', function () {
    $instructions = (new Verify(['a "special" card']))->instructions();

    expect($instructions)->toContain('c1: "a \"special\" card"');
});

it('refuses verify claims that are empty, too many or too long', function (array $claims) {
    new Verify($claims);
})->with([
    'none' => [[]],
    'blank' => [['  ']],
    'eleven' => [array_map(fn ($i) => "claim {$i}", range(1, 11))],
    'too long' => [[str_repeat('a', 201)]],
])->throws(DocumanException::class);

it('does not call an image safe when moderation got no answer', function () {
    expect((new Moderate())->result([])['safe'])->toBeFalse();
});

it('ignores moderation flags it does not know', function () {
    expect((new Moderate())->result(['flags' => ['made_up', 'drugs'], 'reason' => ''])['flags'])->toBe(['drugs']);
});

it('fails readable without a clear yes and gives a reason', function () {
    $result = (new Readable())->result(['passed' => false, 'problems' => ['blurry', 'unknown']]);

    expect($result['problems'])->toBe(['blurry'])
        ->and($result['reason'])->toContain('not clear enough');
});

it('needs at least two labels to classify', function () {
    new Classify(['receipt']);
})->throws(DocumanException::class, 'two to 100 labels');

it('drops tags about the file rather than what it shows', function () {
    $result = (new Describe())->result(['alt' => 'A house', 'description' => '', 'tags' => ['House', 'alt text', 'Photo', 'sun', 'house']]);

    expect($result['tags'])->toBe(['house', 'sun']);
});
