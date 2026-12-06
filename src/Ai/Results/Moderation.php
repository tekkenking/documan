<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

/** What moderate() found. */
final class Moderation extends AiData
{
    /** False when a blocked category was found. */
    public readonly bool $safe;

    /** @var list<string> Every category found, blocked or not, such as 'weapons'. */
    public readonly array $flags;

    public readonly string $reason;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->safe = ($data['safe'] ?? false) === true;
        $this->flags = self::strings($data, 'flags');
        $this->reason = self::text($data, 'reason');
    }
}
