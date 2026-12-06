<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

/** What find() found. Never the text read, only whether each piece was there. */
final class FoundText extends AiData
{
    /** True when every piece of text was found. */
    public readonly bool $passed;

    /** @var array<string, bool> Each piece of text given, and whether it was found. */
    public readonly array $found;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->passed = ($data['passed'] ?? false) === true;
        $this->found = array_map(fn ($found) => $found === true, (array) ($data['found'] ?? []));
    }
}
