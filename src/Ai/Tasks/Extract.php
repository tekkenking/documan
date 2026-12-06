<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

use Tekkenking\Documan\DocumanException;

/**
 * Reads text off an image or PDF: the fields you name, such as 'name' or
 * 'expiry date', or all the readable text when you name none.
 */
final class Extract implements AiTask, NeedsDetail
{
    private const MAX_FIELDS = 30;

    /** @var list<string> */
    private array $fields;

    /**
     * @param array<int, string> $fields
     */
    public function __construct(array $fields = [])
    {
        $fields = array_values(array_unique(array_map(fn ($field) => trim((string) $field), $fields)));
        if (in_array('', $fields, true) || count($fields) > self::MAX_FIELDS) {
            throw new DocumanException('extract() takes up to '.self::MAX_FIELDS.' field names, such as [\'name\', \'expiry date\'].');
        }

        $this->fields = $fields;
    }

    public function name(): string
    {
        return 'extract';
    }

    public function instructions(): string
    {
        if ($this->fields === []) {
            return "extract: copy every piece of readable text in 'text', line by line, exactly as written.";
        }

        return 'extract: copy the value of each field below exactly as written, or an empty string when it is not '
            .'there. Write dates as YYYY-MM-DD.'.$this->fieldList();
    }

    public function schema(): array
    {
        if ($this->fields === []) {
            return self::textSchema();
        }

        $properties = [];
        foreach ($this->fields as $i => $field) {
            //The name rides along as a description, which also helps the model.
            $properties['f'.($i + 1)] = ['type' => 'string', 'description' => $field];
        }

        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }

    public function result(array $answer): array
    {
        if ($this->fields === []) {
            return ['text' => trim((string) ($answer['text'] ?? ''))];
        }

        $result = [];
        foreach ($this->fields as $i => $field) {
            $value = trim((string) ($answer['f'.($i + 1)] ?? ''));
            $result[$field] = $value === '' ? null : $value;
        }

        return $result;
    }

    public function example(): array
    {
        if ($this->fields === []) {
            return ['text' => 'Test text'];
        }

        return array_map(fn (array $property) => 'Test '.$property['description'], $this->schema()['properties']);
    }

    /**
     * A schema with one string, 'text', for every readable word.
     *
     * @return array<string, mixed>
     */
    public static function textSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['text' => ['type' => 'string']],
            'required' => ['text'],
            'additionalProperties' => false,
        ];
    }

    private function fieldList(): string
    {
        $list = '';
        foreach ($this->fields as $i => $field) {
            $list .= "\n- f".($i + 1).': '.json_encode($field, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return $list;
    }
}
