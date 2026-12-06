<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The AI could not answer for a file uploaded with ->inBackground(), after
 * every retry. The file is stored and was never checked.
 */
final class FileAnalysisFailed
{
    use Dispatchable;

    /**
     * @param array<string, mixed> $context What you passed to ->inBackground().
     */
    public function __construct(
        public readonly string $disk,
        public readonly string $baseName,
        public readonly string $error,
        public readonly array $context = [],
    ) {
    }
}
