<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Illuminate\Support\Str;

/**
 * Decides in PHP whether text read off a file contains what you look for,
 * so the answer never rests on the model agreeing. Capitals, accents,
 * punctuation and spacing are ignored. Loose matching also allows one
 * misread letter in a word of six letters or more; anything with a digit,
 * such as an ID number, must match exactly.
 */
final class TextMatcher
{
    /** @var list<string> */
    private array $words;

    public function __construct(string $text)
    {
        $this->words = self::words($text);
    }

    public function contains(string $needle, bool $exact = false): bool
    {
        $wanted = self::words($needle);
        if ($wanted === []) {
            return false;
        }

        $joined = implode(' ', $wanted);
        if (str_contains(' '.implode(' ', $this->words).' ', ' '.$joined.' ')) {
            return true;
        }
        if (preg_match('/\d/', $joined)) {
            //'AB 123456' and 'AB123456' are the same number.
            return str_contains(implode('', $this->words), implode('', $wanted));
        }

        return !$exact && $this->nearlyContains($wanted);
    }

    /**
     * Any run of words that is one letter away from what is wanted, in a
     * word long enough that one letter can't make it a different name.
     *
     * @param list<string> $wanted
     */
    private function nearlyContains(array $wanted): bool
    {
        $count = count($wanted);
        for ($i = 0; $i + $count <= count($this->words); $i++) {
            $window = array_slice($this->words, $i, $count);
            $misreads = 0;
            foreach ($wanted as $j => $word) {
                $distance = levenshtein($word, $window[$j]);
                $misreads += $distance;
                if ($distance > 1 || ($distance === 1 && strlen($word) < 6)) {
                    continue 2;
                }
            }
            if ($misreads <= 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function words(string $text): array
    {
        $plain = strtolower(Str::ascii($text));

        return array_values(array_filter(explode(' ', (string) preg_replace('/[^a-z0-9]+/', ' ', $plain))));
    }
}
