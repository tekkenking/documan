<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

use Carbon\CarbonImmutable;

/** What notExpired() found. */
final class ExpiryCheck extends AiData
{
    public readonly bool $passed;

    /** The expiry date as YYYY-MM-DD, or null when none could be read. */
    public readonly ?string $expires;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->passed = ($data['passed'] ?? false) === true;
        $this->expires = is_string($data['expires'] ?? null) ? $data['expires'] : null;
    }

    /** The expiry date as a date, or null when none could be read. */
    public function expiresOn(): ?CarbonImmutable
    {
        return $this->expires === null ? null : (CarbonImmutable::createFromFormat('!Y-m-d', $this->expires) ?: null);
    }
}
