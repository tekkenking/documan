<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use PHPUnit\Framework\Assert;

/**
 * Answers AI requests in tests without calling any provider, and records
 * what was asked. Start it with Documan::fakeAi().
 */
final class FakeAi implements AiDriver
{
    /** @var array<int, array{prompt: AiPrompt, model: string}> */
    private array $requests = [];

    private ?\Throwable $failure = null;

    /**
     * @param array<string, mixed> $answers Answers by task, such as ['describe' => ['alt' => '...']].
     */
    public function __construct(private array $answers = [])
    {
    }

    /**
     * Make every request fail, to test what happens when the AI is down.
     */
    public function failWith(\Throwable $failure): self
    {
        $this->failure = $failure;

        return $this;
    }

    public function analyze(AiPrompt $prompt, string $model): array
    {
        $this->requests[] = ['prompt' => $prompt, 'model' => $model];
        if ($this->failure) {
            throw $this->failure;
        }

        $answer = [];
        foreach ($prompt->schema['properties'] ?? [] as $task => $schema) {
            $given = $this->answers[$task] ?? null;
            $answer[$task] = is_array($given)
                ? $this->shaped((string) $task, $given, (array) $schema)
                : (array) ($prompt->examples[$task] ?? []);
        }

        return $answer;
    }

    /**
     * A test's answer in the shape the model would give. For verify, one
     * ['passed' => ..., 'reason' => ...] answers every claim; for extract,
     * values are given by field name; for ask, answers by question, with
     * null for one the file doesn't show.
     *
     * @param array<string, mixed> $given
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function shaped(string $task, array $given, array $schema): array
    {
        $properties = (array) ($schema['properties'] ?? []);
        if ($task === 'verify' && array_key_exists('passed', $given)) {
            return array_fill_keys(array_keys($properties), $given + ['reason' => '']);
        }
        if (!in_array($task, ['extract', 'ask'], true) || isset($properties['text'])) {
            return $given;
        }

        $answer = [];
        foreach ($properties as $key => $property) {
            $value = $given[$property['description'] ?? $key] ?? null;
            $answer[$key] = $task === 'ask' ? ['answer' => $value, 'known' => $value !== null] : ($value ?? '');
        }

        return $answer;
    }

    /**
     * @return array<int, array{prompt: AiPrompt, model: string}>
     */
    public function requests(): array
    {
        return $this->requests;
    }

    public function assertSentCount(int $count): void
    {
        Assert::assertCount($count, $this->requests, 'documan sent a different number of AI requests.');
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }
}
