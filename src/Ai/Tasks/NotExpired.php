<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

use DateTimeImmutable;
use Tekkenking\Documan\DocumanException;

/**
 * Checks that a document, such as a licence or passport, has not expired.
 * The model reads the expiry date; PHP compares it with today.
 */
final class NotExpired implements AiCheck, NeedsDetail
{
    /**
     * @param int $minDays How many days it must still be valid for; 0 means today counts.
     */
    public function __construct(private int $minDays = 0)
    {
        if ($minDays < 0) {
            throw new DocumanException('notExpired() takes a number of days of 0 or more.');
        }
    }

    public function name(): string
    {
        return 'expiry';
    }

    public function instructions(): string
    {
        return "expiry: set 'date' to the date the document expires, often labelled expiry, expires, exp, valid "
            ."until or valid thru, as YYYY-MM-DD. Not the issue date or a birth date. When there is no expiry date, "
            ."set it to an empty string.";
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['date' => ['type' => 'string']],
            'required' => ['date'],
            'additionalProperties' => false,
        ];
    }

    public function result(array $answer): array
    {
        $date = trim((string) ($answer['date'] ?? ''));
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            return ['passed' => false, 'expires' => null];
        }

        $lastAccepted = now()->startOfDay()->addDays($this->minDays)->format('Y-m-d');

        return ['passed' => $date >= $lastAccepted, 'expires' => $date];
    }

    public function example(): array
    {
        return ['date' => now()->addYear()->format('Y-m-d')];
    }

    public function failure(array $result): ?string
    {
        if (($result['passed'] ?? false) === true) {
            return null;
        }

        $expires = $result['expires'] ?? null;
        if ($expires === null) {
            return 'This file was not accepted: no expiry date could be found on it.';
        }

        return $expires < now()->format('Y-m-d')
            ? "This file was not accepted: it expired on {$expires}."
            : "This file was not accepted: it expires on {$expires}, which is too soon.";
    }
}
