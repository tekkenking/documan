<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

/** The tokens a request used, from the claude and gpt connections. */
final class TokenUsage extends AiData
{
    public readonly int $inputTokens;

    public readonly int $outputTokens;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->inputTokens = (int) ($data['input_tokens'] ?? 0);
        $this->outputTokens = (int) ($data['output_tokens'] ?? 0);
    }

    /**
     * What the request cost, at these prices per million tokens.
     */
    public function cost(float $inputPrice, float $outputPrice): float
    {
        return ($this->inputTokens * $inputPrice + $this->outputTokens * $outputPrice) / 1_000_000;
    }
}
