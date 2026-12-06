<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

/**
 * Sends one image to an AI model and returns its answer. Write your own to
 * use another provider, and name the class as a connection's driver:
 *
 *     'local' => ['driver' => \App\Documan\OllamaDriver::class, 'model' => '...'],
 *
 * The constructor receives the connection's settings array.
 */
interface AiDriver
{
    /**
     * The answer as decoded JSON that follows $prompt->schema.
     *
     * @return array<string, mixed>
     *
     * @throws DocumanAiException When the model can't be reached, declines, or answers in another shape.
     */
    public function analyze(AiPrompt $prompt, string $model): array;
}
