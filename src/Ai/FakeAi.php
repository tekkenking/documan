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
        foreach (array_keys($prompt->schema['properties'] ?? []) as $task) {
            $answer[$task] = $this->answers[$task] ?? self::defaults()[$task] ?? [];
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

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function defaults(): array
    {
        return ['describe' => ['alt' => 'A test image', 'description' => 'A test image.', 'tags' => ['test']]];
    }
}
