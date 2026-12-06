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
            $answer[$task] = $this->answerFor((string) $task, (array) $schema);
        }

        return $answer;
    }

    /**
     * The answer given for the task, or one that passes. For verify, one
     * ['passed' => ..., 'reason' => ...] answers every claim.
     *
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function answerFor(string $task, array $schema): array
    {
        $given = $this->answers[$task] ?? null;
        if ($task === 'verify' && (!is_array($given) || array_key_exists('passed', $given))) {
            $each = is_array($given) ? $given + ['reason' => ''] : ['passed' => true, 'reason' => 'It matches.'];

            return array_fill_keys(array_keys($schema['properties'] ?? []), $each);
        }
        if ($task === 'classify' && $given === null) {
            return ['label' => $schema['properties']['label']['enum'][0] ?? null];
        }

        return is_array($given) ? $given : (self::defaults()[$task] ?? []);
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
        return [
            'describe' => ['alt' => 'A test image', 'description' => 'A test image.', 'tags' => ['test']],
            'moderate' => ['flags' => [], 'reason' => ''],
            'readable' => ['passed' => true, 'problems' => [], 'reason' => ''],
        ];
    }
}
