<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

use Tekkenking\Documan\DocumanException;

/**
 * Your own questions about a file, each answered as text, a number, yes
 * or no, or a list. An answer the model can't give is null. It never
 * refuses an upload: use verifyIf() for that.
 */
final class Ask implements AiTask
{
    public const TYPES = [
        'text' => ['type' => 'string'],
        'number' => ['type' => 'number'],
        'boolean' => ['type' => 'boolean'],
        'list' => ['type' => 'array', 'items' => ['type' => 'string']],
    ];

    private const MAX_QUESTIONS = 10;

    /** @var array<string, string> Each question, and the type of its answer. */
    private array $questions;

    /**
     * @param array<string, string> $questions
     */
    public function __construct(array $questions)
    {
        if ($questions === [] || count($questions) > self::MAX_QUESTIONS) {
            throw new DocumanException('ask() takes one to '.self::MAX_QUESTIONS.' questions.');
        }
        foreach ($questions as $question => $type) {
            if (trim((string) $question) === '' || mb_strlen((string) $question) > 300) {
                throw new DocumanException('Each ask() question must be 1 to 300 characters.');
            }
            if (!isset(self::TYPES[$type])) {
                throw new DocumanException("ask() answers can be 'text', 'number', 'boolean' or 'list', not '{$type}'.");
            }
        }

        $this->questions = $questions;
    }

    /** The same task with one more question. */
    public function with(string $question, string $type): self
    {
        return new self(array_merge($this->questions, [trim($question) => $type]));
    }

    public function name(): string
    {
        return 'ask';
    }

    public function instructions(): string
    {
        $list = '';
        $i = 0;
        foreach (array_keys($this->questions) as $question) {
            $list .= "\n- q".(++$i).': '.json_encode((string) $question, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return 'ask: answer each question about the file from what it shows. Set \'known\' to false, with any '
            .'placeholder answer, when the file does not show the answer; never guess.'.$list;
    }

    public function schema(): array
    {
        $properties = [];
        $i = 0;
        foreach ($this->questions as $question => $type) {
            $properties['q'.(++$i)] = [
                'type' => 'object',
                'description' => (string) $question,
                'properties' => ['answer' => self::TYPES[$type], 'known' => ['type' => 'boolean']],
                'required' => ['answer', 'known'],
                'additionalProperties' => false,
            ];
        }

        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }

    public function result(array $answer): array
    {
        $result = [];
        $i = 0;
        foreach ($this->questions as $question => $type) {
            $item = (array) ($answer['q'.(++$i)] ?? []);
            $result[(string) $question] = ($item['known'] ?? false) === true ? self::typed($item['answer'] ?? null, $type) : null;
        }

        return $result;
    }

    public function example(): array
    {
        $examples = ['text' => 'Test answer', 'number' => 1, 'boolean' => true, 'list' => ['test']];
        $answer = [];
        $i = 0;
        foreach ($this->questions as $type) {
            $answer['q'.(++$i)] = ['answer' => $examples[$type], 'known' => true];
        }

        return $answer;
    }

    /** The answer as its type, or null when it is not one. */
    private static function typed(mixed $value, string $type): mixed
    {
        return match ($type) {
            'text' => is_scalar($value) ? trim((string) $value) : null,
            'number' => is_numeric($value) ? $value + 0 : null,
            'boolean' => is_bool($value) ? $value : null,
            'list' => is_array($value) ? array_values(array_filter($value, 'is_string')) : null,
            default => null,
        };
    }
}
