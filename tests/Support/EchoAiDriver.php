<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Tests\Support;

use Tekkenking\Documan\Ai\AiDriver;
use Tekkenking\Documan\Ai\AiPrompt;

/**
 * A connection that answers with the model it was asked to use.
 */
final class EchoAiDriver implements AiDriver
{
    public function __construct(private array $settings = [])
    {
    }

    public function analyze(AiPrompt $prompt, string $model): array
    {
        return ['describe' => ['alt' => "answered by {$model}", 'description' => '', 'tags' => []]];
    }
}
