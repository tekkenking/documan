<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

/** What readable() found. */
final class Readability extends AiData
{
    public readonly bool $passed;

    /** @var list<string> Such as 'blurry', 'too_dark', 'glare' or 'cut_off'. */
    public readonly array $problems;

    public readonly string $reason;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->passed = ($data['passed'] ?? false) === true;
        $this->problems = self::strings($data, 'problems');
        $this->reason = self::text($data, 'reason');
    }
}
