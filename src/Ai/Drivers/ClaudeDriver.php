<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Drivers;

use Anthropic\Client;
use Anthropic\Messages\Base64ImageSource;
use Anthropic\Messages\Base64PDFSource;
use Anthropic\Messages\DocumentBlockParam;
use Anthropic\Messages\ImageBlockParam;
use Anthropic\Messages\Message;
use Anthropic\Messages\TextBlockParam;
use Anthropic\RequestOptions;
use Tekkenking\Documan\Ai\AiDriver;
use Tekkenking\Documan\Ai\AiPrompt;
use Tekkenking\Documan\Ai\DocumanAiException;
use Tekkenking\Documan\Ai\ReportsUsage;

/**
 * Claude, through Anthropic's official PHP SDK (composer require anthropic-ai/sdk).
 */
final class ClaudeDriver implements AiDriver, ReportsUsage
{
    /** @var array{input_tokens: int, output_tokens: int}|null */
    private ?array $usage = null;

    /**
     * @param array<string, mixed> $settings The connection's settings.
     */
    public function __construct(private array $settings, private string $connection = 'claude')
    {
        if (!class_exists(Client::class)) {
            throw new DocumanAiException("documan: the {$connection} AI connection needs Anthropic's SDK: composer require anthropic-ai/sdk");
        }
    }

    public function analyze(AiPrompt $prompt, string $model): array
    {
        $outputConfig = ['format' => ['type' => 'json_schema', 'schema' => $prompt->schema]];
        if (!empty($this->settings['effort'])) {
            $outputConfig['effort'] = $this->settings['effort'];
        }

        $message = $this->client()->messages->create(
            model: $model,
            maxTokens: (int) ($this->settings['max_tokens'] ?? 4096),
            system: $prompt->system,
            messages: [['role' => 'user', 'content' => [$this->fileBlock($prompt), TextBlockParam::with(text: $prompt->instructions)]]],
            outputConfig: $outputConfig,
            requestOptions: RequestOptions::with(timeout: (float) ($this->settings['timeout'] ?? 30)),
        );

        $this->usage = ['input_tokens' => $message->usage->inputTokens, 'output_tokens' => $message->usage->outputTokens];

        return $this->answer($message);
    }

    public function lastUsage(): ?array
    {
        return $this->usage;
    }

    private function fileBlock(AiPrompt $prompt): ImageBlockParam|DocumentBlockParam
    {
        return $prompt->isDocument()
            ? DocumentBlockParam::with(source: Base64PDFSource::with(data: $prompt->imageBase64()))
            : ImageBlockParam::with(source: Base64ImageSource::with(data: $prompt->imageBase64(), mediaType: $prompt->mediaType));
    }

    /**
     * @return array<string, mixed>
     */
    private function answer(Message $message): array
    {
        if ($message->stopReason === 'refusal') {
            throw DocumanAiException::declined($this->connection, $message->stopDetails?->category);
        }
        if ($message->stopReason === 'max_tokens') {
            throw DocumanAiException::badAnswer($this->connection, 'the answer was cut off; raise max_tokens');
        }

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $data = json_decode($block->text, true);

                return is_array($data) ? $data : throw DocumanAiException::badAnswer($this->connection, 'it is not JSON');
            }
        }

        throw DocumanAiException::badAnswer($this->connection, 'it has no text');
    }

    private function client(): Client
    {
        $key = $this->settings['api_key'] ?? null;
        $baseUrl = $this->settings['base_url'] ?? null;
        $baseUrl = is_string($baseUrl) && $baseUrl !== '' ? $baseUrl : null;

        //No key in the config: the SDK finds one itself, such as ANTHROPIC_API_KEY.
        return is_string($key) && $key !== ''
            ? new Client(apiKey: $key, baseUrl: $baseUrl)
            : new Client(baseUrl: $baseUrl);
    }
}
