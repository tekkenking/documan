<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

/**
 * Everything the AI answered about one file: $result['ai'] from an upload,
 * what Documan::analyze()->run() returns, and $event->result. Each feature
 * asked for is a typed property; the others are null.
 *
 *     $ai->describe->alt;          // 'A golden retriever catching a red frisbee'
 *     $ai->verify->passed;         // true
 *     $ai->extract['expiry date']; // '2029-05-31'
 *
 * It also reads like an array, so $ai['describe']['alt'] works too.
 */
final class AiResult extends AiData
{
    public readonly ?Description $describe;

    public readonly ?Verification $verify;

    public readonly ?Moderation $moderate;

    public readonly ?Readability $readable;

    public readonly ?Classification $classify;

    /** @var array<string, string|null>|null Each field asked for, or ['text' => ...] when none were named. */
    public readonly ?array $extract;

    public readonly ?FoundText $find;

    public readonly ?ExpiryCheck $expiry;

    /** @var array<string, mixed>|null Each question, and its answer or null. */
    public readonly ?array $ask;

    public readonly ?FocusPoint $focus;

    public readonly ?SuggestedName $name;

    public readonly ?Redaction $redact;

    /** The connection and model that answered. */
    public readonly ?string $connection;

    public readonly ?string $model;

    public readonly ?TokenUsage $usage;

    /** Why the AI failed, when the upload went ahead without an answer. */
    public readonly ?string $error;

    /** True when the answer will come later, as a FileAnalyzed event. */
    public readonly bool $queued;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->describe = self::part($data, 'describe', Description::class);
        $this->verify = self::part($data, 'verify', Verification::class);
        $this->moderate = self::part($data, 'moderate', Moderation::class);
        $this->readable = self::part($data, 'readable', Readability::class);
        $this->classify = self::part($data, 'classify', Classification::class);
        $this->find = self::part($data, 'find', FoundText::class);
        $this->expiry = self::part($data, 'expiry', ExpiryCheck::class);
        $this->focus = self::part($data, 'focus', FocusPoint::class);
        $this->name = self::part($data, 'name', SuggestedName::class);
        $this->redact = self::part($data, 'redact', Redaction::class);
        $this->usage = self::part($data, 'usage', TokenUsage::class);
        $this->extract = is_array($data['extract'] ?? null) ? $data['extract'] : null;
        $this->ask = is_array($data['ask'] ?? null) ? $data['ask'] : null;
        $this->connection = is_string($data['connection'] ?? null) ? $data['connection'] : null;
        $this->model = is_string($data['model'] ?? null) ? $data['model'] : null;
        $this->error = is_string($data['error'] ?? null) ? $data['error'] : null;
        $this->queued = ($data['queued'] ?? false) === true;
    }

    /**
     * True when every check asked for passed, or none was asked.
     */
    public function passed(): bool
    {
        return $this->failedChecks() === [];
    }

    /**
     * The checks that failed, by name: 'verify', 'moderate', 'readable', 'find' or 'expiry'.
     *
     * @return list<string>
     */
    public function failedChecks(): array
    {
        $outcomes = [
            'verify' => $this->verify?->passed,
            'moderate' => $this->moderate?->safe,
            'readable' => $this->readable?->passed,
            'find' => $this->find?->passed,
            'expiry' => $this->expiry?->passed,
        ];

        return array_keys(array_filter($outcomes, fn (?bool $passed) => $passed === false));
    }

    /**
     * @template T of AiData
     * @param array<string, mixed> $data
     * @param class-string<T> $class
     * @return T|null
     */
    private static function part(array $data, string $key, string $class): ?AiData
    {
        return is_array($data[$key] ?? null) ? new $class($data[$key]) : null;
    }
}
