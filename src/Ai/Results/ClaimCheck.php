<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

/** One claim given to verifyIf(), such as 'a driver licence'. */
final class ClaimCheck extends AiData
{
    public readonly string $claim;

    public readonly bool $passed;

    public readonly string $reason;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->claim = self::text($data, 'claim');
        $this->passed = ($data['passed'] ?? false) === true;
        $this->reason = self::text($data, 'reason');
    }
}
