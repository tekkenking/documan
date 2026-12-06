<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

/**
 * Checks the image is clear enough to use: not blurry, dark or cut off,
 * and any text in it can be read.
 */
final class Readable implements AiCheck, NeedsDetail
{
    public const PROBLEMS = ['blurry', 'too_dark', 'too_bright', 'glare', 'cut_off', 'too_small', 'covered'];

    public function name(): string
    {
        return 'readable';
    }

    public function instructions(): string
    {
        return "readable: is the image clear enough to use? 'passed' is false when the main subject is blurry, too "
            .'dark, too bright, hidden by glare, cut off at the edges, too small to make out, or covered by something. '
            ."When the image is a document, card or receipt, every part of its text must be legible. 'problems' lists "
            ."which of those apply. 'reason' is one short, polite sentence telling the uploader what to fix, or empty.";
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'passed' => ['type' => 'boolean'],
                'problems' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::PROBLEMS]],
                'reason' => ['type' => 'string'],
            ],
            'required' => ['passed', 'problems', 'reason'],
            'additionalProperties' => false,
        ];
    }

    public function result(array $answer): array
    {
        $passed = ($answer['passed'] ?? false) === true;
        $reason = trim((string) ($answer['reason'] ?? ''));

        return [
            'passed' => $passed,
            'problems' => array_values(array_intersect((array) ($answer['problems'] ?? []), self::PROBLEMS)),
            'reason' => $reason !== '' || $passed ? $reason : 'The image is not clear enough. Please upload a sharper, well-lit photo.',
        ];
    }

    public function example(): array
    {
        return ['passed' => true, 'problems' => [], 'reason' => ''];
    }

    public function failure(array $result): ?string
    {
        return ($result['passed'] ?? false) === true ? null : 'This file was not accepted: '.$result['reason'];
    }
}
