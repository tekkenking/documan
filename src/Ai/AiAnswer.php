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
     * @param array{input_tokens: int, output_tokens: int}|null $usage Tokens used, when the driver reports them.
     */
    public function __construct(
        public readonly array $data,
        public readonly string $connection,
        public readonly string $model,
        public readonly ?array $usage = null,
    ) {
    }
}
