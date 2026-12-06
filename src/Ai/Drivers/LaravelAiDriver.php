<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Drivers;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Tekkenking\Documan\Ai\AiDriver;
use Tekkenking\Documan\Ai\AiPrompt;
use Tekkenking\Documan\Ai\DocumanAiException;
use Tekkenking\Documan\Ai\Drivers\LaravelAi\DocumanAgent;

/**
 * Any provider the Laravel AI SDK supports (composer require laravel/ai),
 * such as Gemini or a local Ollama model, with the keys already in
 * config/ai.php. 'provider' names one of its providers; leave 'model' out
 * to use that provider's default.
 */
final class LaravelAiDriver implements AiDriver
{
    public const DEFAULT_MODEL = 'default';

    /**
     * @param array<string, mixed> $settings The connection's settings.
     */
    public function __construct(private array $settings, private string $connection = 'laravel-ai')
    {
        if (!interface_exists(Agent::class)) {
            throw new DocumanAiException("documan: the {$connection} AI connection needs the Laravel AI SDK: composer require laravel/ai");
        }
    }

    public function analyze(AiPrompt $prompt, string $model): array
    {
        $attachment = $prompt->isDocument()
            ? Document::fromString($prompt->image, AiPrompt::PDF)
            : Image::fromBase64($prompt->imageBase64(), $prompt->mediaType);

        $response = (new DocumanAgent($prompt->system, $prompt->schema))->prompt(
            $prompt->instructions,
            attachments: [$attachment],
            provider: $this->settings['provider'] ?? null,
            model: $model === self::DEFAULT_MODEL ? null : $model,
            timeout: (int) ($this->settings['timeout'] ?? 30),
        );

        //The SDK gives an empty array when the answer wasn't valid JSON.
        $data = $response->toArray();
        if ($data === []) {
            throw DocumanAiException::badAnswer($this->connection, 'the answer was not valid JSON');
        }

        return $data;
    }
}
