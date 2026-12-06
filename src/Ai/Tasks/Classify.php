<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

use Tekkenking\Documan\DocumanException;

/**
 * Picks which of your labels fits the image best, such as 'receipt' or
 * 'selfie'. It never fails an upload: check the label yourself, or use
 * verifyIf() to require one.
 */
final class Classify implements AiTask
{
    private const MAX_LABELS = 100;

    /** @var list<string> */
    private array $labels;

    /**
     * @param array<int, string> $labels
     */
    public function __construct(array $labels)
    {
        $labels = array_values(array_unique(array_map(fn ($label) => trim((string) $label), $labels)));
        if (count($labels) < 2 || count($labels) > self::MAX_LABELS || in_array('', $labels, true)) {
            throw new DocumanException('classify() needs two to '.self::MAX_LABELS.' labels, such as [\'receipt\', \'invoice\', \'other\'].');
        }

        $this->labels = $labels;
    }

    public function name(): string
    {
        return 'classify';
    }

    public function instructions(): string
    {
        return "classify: set 'label' to the one label from the list that fits the image best.";
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['label' => ['type' => 'string', 'enum' => $this->labels]],
            'required' => ['label'],
            'additionalProperties' => false,
        ];
    }

    public function result(array $answer): array
    {
        $label = $answer['label'] ?? null;

        return ['label' => in_array($label, $this->labels, true) ? $label : null];
    }

    public function example(): array
    {
        return ['label' => $this->labels[0]];
    }
}
