<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

/** What describe() found: alt text, a description and tags. */
final class Description extends AiData
{
    /** For screen readers, at most 125 characters by default. */
    public readonly string $alt;

    /** One to three sentences. */
    public readonly string $description;

    /** @var list<string> For search. */
    public readonly array $tags;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->alt = self::text($data, 'alt');
        $this->description = self::text($data, 'description');
        $this->tags = self::strings($data, 'tags');
    }
}
