<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

use Tekkenking\Documan\DocumanException;

/**
 * Flags content a site may not want to show. The image fails when it has a
 * flag from the blocked list; the other flags are only reported.
 */
final class Moderate implements AiCheck
{
    public const CATEGORIES = [
        'sexual' => 'nudity or sexual content',
        'violence' => 'violence, gore or serious injury',
        'hate' => 'hate symbols or hateful text',
        'self_harm' => 'self-harm',
        'drugs' => 'illegal drugs or drug use',
        'weapons' => 'weapons',
    ];

    public const DEFAULT_BLOCK = ['sexual', 'violence', 'hate', 'self_harm'];

    /** @var list<string> */
    private array $block;

    /**
     * @param array<int, string> $block The categories that fail the check.
     */
    public function __construct(array $block = self::DEFAULT_BLOCK)
    {
        $unknown = array_diff($block, array_keys(self::CATEGORIES));
        if ($unknown !== []) {
            throw new DocumanException('Unknown moderation categories: '.implode(', ', $unknown)
                .'. Use: '.implode(', ', array_keys(self::CATEGORIES)).'.');
        }

        $this->block = array_values(array_unique($block));
    }

    /**
     * The blocked list given, else the one in the config, else the default.
     *
     * @param array<string, mixed> $aiSettings The 'ai' section of config/documan.php.
     * @param array<int, string>|null $block
     */
    public static function forSettings(array $aiSettings, ?array $block = null): self
    {
        $configured = $aiSettings['features']['moderate']['block'] ?? null;

        return new self($block ?? (is_array($configured) ? $configured : self::DEFAULT_BLOCK));
    }

    public function name(): string
    {
        return 'moderate';
    }

    public function instructions(): string
    {
        $list = '';
        foreach (self::CATEGORIES as $key => $meaning) {
            $list .= "\n- {$key}: {$meaning}";
        }

        return "moderate: list in 'flags' each of these the image clearly contains, or none:".$list."\n"
            ."Medical, educational, news and artistic images still get the flag; the website decides. 'reason' is "
            .'one short sentence on what was flagged, or empty.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'flags' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(self::CATEGORIES)]],
                'reason' => ['type' => 'string'],
            ],
            'required' => ['flags', 'reason'],
            'additionalProperties' => false,
        ];
    }

    public function result(array $answer): array
    {
        //No answer is not a clean bill of health.
        if (!is_array($answer['flags'] ?? null)) {
            return ['safe' => false, 'flags' => [], 'reason' => 'The file could not be checked.'];
        }

        $flags = array_values(array_unique(array_intersect($answer['flags'], array_keys(self::CATEGORIES))));

        return [
            'safe' => array_intersect($flags, $this->block) === [],
            'flags' => $flags,
            'reason' => trim((string) ($answer['reason'] ?? '')),
        ];
    }

    public function example(): array
    {
        return ['flags' => [], 'reason' => ''];
    }

    public function failure(array $result): ?string
    {
        //The flags stay in the result; the uploader gets a plain message.
        return ($result['safe'] ?? false) === true ? null : 'This file was not accepted because it may contain unsuitable content.';
    }
}
