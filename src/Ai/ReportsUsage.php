<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

/**
 * A driver that can say how many tokens its last request used, so the
 * upload result can show what each file cost.
 */
interface ReportsUsage
{
    /**
     * @return array{input_tokens: int, output_tokens: int}|null
     */
    public function lastUsage(): ?array;
}
