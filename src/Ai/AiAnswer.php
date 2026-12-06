<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

/**
 * A model's answer, with the connection and model that gave it.
 */
final class AiAnswer
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public readonly array $data,
        public readonly string $connection,
        public readonly string $model,
    ) {
    }
}
