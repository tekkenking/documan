<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The AI answered for a file uploaded with ->inBackground(). $result is
 * what the upload's ['ai'] would have held.
 */
final class FileAnalyzed
{
    use Dispatchable;

    /**
     * @param array<string, mixed> $result
     * @param array<string, mixed> $context What you passed to ->inBackground().
     */
    public function __construct(
        public readonly string $disk,
        public readonly string $baseName,
        public readonly array $result,
        public readonly array $context = [],
    ) {
    }
}
