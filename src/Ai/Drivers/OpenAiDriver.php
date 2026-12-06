<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Drivers;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Tekkenking\Documan\Ai\AiDriver;
use Tekkenking\Documan\Ai\AiPrompt;
use Tekkenking\Documan\Ai\DocumanAiException;
use Tekkenking\Documan\Ai\ReportsUsage;

/**
 * GPT, through OpenAI's Responses API and Laravel's HTTP client, so it
 * needs no extra package and tests can fake it with Http::fake().
 */
final class OpenAiDriver implements AiDriver, ReportsUsage
{
    /** @var array{input_tokens: int, output_tokens: int}|null */
    private ?array $usage = null;

    private const URL = 'https://api.openai.com/v1/responses';

    /**
     * @param array<string, mixed> $settings The connection's settings.
     */
    public function __construct(private array $settings, private string $connection = 'gpt')
    {
    }

    public function analyze(AiPrompt $prompt, string $model): array
    {
        $key = $this->settings['api_key'] ?? null;
        if (!is_string($key) || $key === '') {
            throw new DocumanAiException("documan: set the api_key for the {$this->connection} AI connection (OPENAI_API_KEY).");
        }

        $response = Http::withToken($key)
            ->timeout((int) ($this->settings['timeout'] ?? 30))
            ->post($this->settings['url'] ?? self::URL, $this->body($prompt, $model));

        if ($response->failed()) {
            throw new DocumanAiException("documan: the {$this->connection} AI connection returned HTTP {$response->status()}.");
        }
        $this->usage = is_array($response->json('usage'))
            ? ['input_tokens' => (int) $response->json('usage.input_tokens', 0), 'output_tokens' => (int) $response->json('usage.output_tokens', 0)]
            : null;

        return $this->answer($response);
    }

    public function lastUsage(): ?array
    {
        return $this->usage;
    }

    /**
     * @return array<string, string>
     */
    private function filePart(AiPrompt $prompt): array
    {
        $data = "data:{$prompt->mediaType};base64,".$prompt->imageBase64();

        return $prompt->isDocument()
            ? ['type' => 'input_file', 'filename' => 'document.pdf', 'file_data' => $data]
            : ['type' => 'input_image', 'image_url' => $data];
    }

    /**
     * @return array<string, mixed>
     */
    private function body(AiPrompt $prompt, string $model): array
    {
        return [
            'model' => $model,
            'instructions' => $prompt->system,
            'input' => [['role' => 'user', 'content' => [
                ['type' => 'input_text', 'text' => $prompt->instructions],
                $this->filePart($prompt),
            ]]],
            'text' => ['format' => ['type' => 'json_schema', 'name' => 'documan_analysis', 'schema' => $prompt->schema, 'strict' => true]],
            'max_output_tokens' => (int) ($this->settings['max_tokens'] ?? 4096),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function answer(Response $response): array
    {
        if ($response->json('status') === 'incomplete') {
            throw DocumanAiException::badAnswer($this->connection, 'it is incomplete ('.$response->json('incomplete_details.reason', 'no reason').')');
        }

        foreach ((array) $response->json('output', []) as $item) {
            foreach (($item['type'] ?? null) === 'message' ? (array) ($item['content'] ?? []) : [] as $part) {
                if (($part['type'] ?? null) === 'refusal') {
                    throw DocumanAiException::declined($this->connection, is_string($part['refusal'] ?? null) ? $part['refusal'] : null);
                }
                if (($part['type'] ?? null) === 'output_text') {
                    $data = json_decode((string) ($part['text'] ?? ''), true);

                    return is_array($data) ? $data : throw DocumanAiException::badAnswer($this->connection, 'it is not JSON');
                }
            }
        }

        throw DocumanAiException::badAnswer($this->connection, 'it has no text');
    }
}
