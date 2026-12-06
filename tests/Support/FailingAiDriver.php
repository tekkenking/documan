<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Tests\Support;

use Tekkenking\Documan\Ai\AiDriver;
use Tekkenking\Documan\Ai\AiPrompt;
use Tekkenking\Documan\Ai\DocumanAiException;

/**
 * A connection that is always down.
 */
final class FailingAiDriver implements AiDriver
{
    public function __construct(array $settings = [])
    {
    }

    public function analyze(AiPrompt $prompt, string $model): array
    {
        throw new DocumanAiException('the provider is down');
    }
}
