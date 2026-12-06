<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

/** What verifyIf() found: whether every claim held, and each one's answer. */
final class Verification extends AiData
{
    public readonly bool $passed;

    /** Why the first failed claim failed, or why the first passed. */
    public readonly string $reason;

    /** @var list<ClaimCheck> */
    public readonly array $checks;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->passed = ($data['passed'] ?? false) === true;
        $this->reason = self::text($data, 'reason');
        $this->checks = array_values(array_map(fn ($check) => new ClaimCheck((array) $check), (array) ($data['checks'] ?? [])));
    }
}
