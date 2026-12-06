<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

use Tekkenking\Documan\Ai\TextMatcher;
use Tekkenking\Documan\DocumanException;

/**
 * Checks that text, such as a name or an ID number, is on the file. The
 * model only copies out the text, without being told what is looked for;
 * PHP does the matching. The result holds yes or no, never the text.
 */
final class Find implements AiCheck, NeedsDetail
{
    private const MAX_NEEDLES = 20;

    /** @var array<string|int, bool> What to find, and whether it must match exactly. */
    private array $needles;

    /**
     * @param array<string|int, bool> $needles
     */
    private function __construct(array $needles)
    {
        if ($needles === [] || count($needles) > self::MAX_NEEDLES || isset($needles[''])) {
            throw new DocumanException('find() needs one to '.self::MAX_NEEDLES.' pieces of text, such as ->find(\'Temitayo\').');
        }

        $this->needles = $needles;
    }

    /**
     * @param array<int, string> $texts
     */
    public static function of(array $texts, bool $exact = false): self
    {
        return new self(self::needles($texts, $exact));
    }

    /**
     * The same check with more to find.
     *
     * @param array<int, string> $texts
     */
    public function with(array $texts, bool $exact = false): self
    {
        return new self(array_replace($this->needles, self::needles($texts, $exact)));
    }

    /**
     * @param array<int, string> $texts
     * @return array<string|int, bool>
     */
    private static function needles(array $texts, bool $exact): array
    {
        $needles = [];
        foreach ($texts as $text) {
            $needles[trim((string) $text)] = $exact;
        }

        return $needles;
    }

    public function name(): string
    {
        return 'find';
    }

    public function instructions(): string
    {
        return "find: copy every piece of readable text in 'text', line by line, exactly as written, including names, numbers and dates.";
    }

    public function schema(): array
    {
        return Extract::textSchema();
    }

    public function result(array $answer): array
    {
        $matcher = new TextMatcher((string) ($answer['text'] ?? ''));
        $found = [];
        foreach ($this->needles as $needle => $exact) {
            $found[(string) $needle] = $matcher->contains((string) $needle, $exact);
        }

        return ['passed' => !in_array(false, $found, true), 'found' => $found];
    }

    public function example(): array
    {
        return ['text' => implode("\n", array_map('strval', array_keys($this->needles)))];
    }

    public function failure(array $result): ?string
    {
        //What was looked for is not repeated, as it may be a number the uploader should not learn.
        return ($result['passed'] ?? false) === true ? null : "This file was not accepted: the details on it don't match the ones we have.";
    }
}
