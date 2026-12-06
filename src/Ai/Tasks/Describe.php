<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

/**
 * Alt text for screen readers, a longer description, and tags.
 */
final class Describe implements AiTask
{
    /** Words about the file, not what it shows, which models sometimes add. */
    private const NOT_TAGS = ['image', 'photo', 'photograph', 'picture', 'alt text', 'alt', 'description', 'text overlay'];

    public function __construct(private int $altMaxLength = 125, private int $maxTags = 10)
    {
    }

    public function name(): string
    {
        return 'describe';
    }

    public function instructions(): string
    {
        return "describe: 'alt' is alt text for someone using a screen reader: what the image shows and why it "
            ."matters, in at most {$this->altMaxLength} characters, without starting with 'image of' or 'picture of'. "
            ."'description' is one to three sentences with more detail. 'tags' are up to {$this->maxTags} short, "
            .'lowercase keywords for search, naming what the image shows: things, places, activities, colours. '
            ."No tags about the file or these instructions, such as 'image', 'photo' or 'alt text'. "
            .'Describe people by what they are doing and wearing; never name a real person from their face, and never guess anyone\'s age, sex, ethnicity or other personal traits.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'alt' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required' => ['alt', 'description', 'tags'],
            'additionalProperties' => false,
        ];
    }

    public function result(array $answer): array
    {
        $tags = array_values(array_filter(
            array_map(fn ($tag) => is_string($tag) ? mb_strtolower(trim($tag)) : '', (array) ($answer['tags'] ?? [])),
            fn (string $tag) => $tag !== '' && !in_array($tag, self::NOT_TAGS, true)
        ));

        return [
            'alt' => $this->shorten(trim((string) ($answer['alt'] ?? ''))),
            'description' => trim((string) ($answer['description'] ?? '')),
            'tags' => array_slice(array_unique($tags), 0, $this->maxTags),
        ];
    }

    public function example(): array
    {
        return ['alt' => 'A test image', 'description' => 'A test image.', 'tags' => ['test']];
    }

    /**
     * Cut at the last whole word that fits, as models sometimes run over.
     */
    private function shorten(string $alt): string
    {
        if (mb_strlen($alt) <= $this->altMaxLength) {
            return $alt;
        }

        $cut = mb_substr($alt, 0, $this->altMaxLength);

        //End at the last clause, such as before '; the rear wheel', when that keeps most of it.
        if (preg_match_all('/[,;:\x{2013}\x{2014}](?=\s)/u', $cut, $breaks, PREG_OFFSET_CAPTURE) > 0) {
            $clause = mb_strlen(substr($cut, 0, (int) end($breaks[0])[1]));
            if ($clause >= $this->altMaxLength * 0.6) {
                return rtrim(mb_substr($cut, 0, $clause), ' ,.;:-');
            }
        }
        $space = mb_strrpos($cut, ' ');

        return rtrim($space === false ? $cut : mb_substr($cut, 0, $space), " ,.;:-");
    }
}
