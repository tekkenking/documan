<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Tekkenking\Documan\Ai\Results\AiResult;

/**
 * A file uploaded with ->inBackground() failed a check. It is already
 * stored: delete it, hide it, or ask for another. Fired after FileAnalyzed.
 */
final class FileFailedCheck
{
    use Dispatchable;

    /**
     * @param string $check The check that failed, such as 'verify' or 'moderate'.
     * @param string $message Why, worded for the person who uploaded it.
     * @param AiResult $result Everything the AI answered.
     * @param array<string, mixed> $context What you passed to ->inBackground().
     */
    public function __construct(
        public readonly string $disk,
        public readonly string $baseName,
        public readonly string $check,
        public readonly string $message,
        public readonly AiResult $result,
        public readonly array $context = [],
    ) {
    }
}
