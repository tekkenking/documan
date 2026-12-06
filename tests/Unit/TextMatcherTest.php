<?php

declare(strict_types=1);

use Tekkenking\Documan\Ai\TextMatcher;

/*
|--------------------------------------------------------------------------
| Matching text read off a file
|--------------------------------------------------------------------------
*/

it('decides whether the text contains what is looked for', function (string $text, string $needle, bool $exact, bool $expected) {
    expect((new TextMatcher($text))->contains($needle, $exact))->toBe($expected);
})->with([
    'capitals' => ['NAME: TEMITAYO', 'temitayo', false, true],
    'accents' => ['Adéyẹmí', 'Adeyemi', false, true],
    'punctuation and spacing' => ["Adeyemi,\n  Temitayo", 'Adeyemi Temitayo', false, true],
    'a whole name in order' => ['TEMITAYO ADEYEMI', 'Temitayo Adeyemi', false, true],
    'a whole name out of order' => ['ADEYEMI TEMITAYO', 'Temitayo Adeyemi', false, false],
    'part of a word' => ['JOANNA SMITH', 'Ann', false, false],
    'one misread letter in a long word' => ['ADEYEMl', 'Adeyemi', false, true],
    'one misread letter, exact' => ['ADEYEMl', 'Adeyemi', true, false],
    'two misread letters' => ['ADEYMl', 'Adeyemi', false, false],
    'one letter in a short word' => ['TOBI', 'Tomi', false, false],
    'one letter in each of two words' => ['TEMITAYA ADEYEMl', 'Temitayo Adeyemi', false, false],
    'an ID number, spaced' => ['LICENCE NO: AB 123 456', 'AB123456', false, true],
    'an ID number, one digit off' => ['AB123457', 'AB123456', false, false],
    'nothing to find' => ['TEMITAYO', '  ', false, false],
    'no text' => ['', 'Temitayo', false, false],
]);
