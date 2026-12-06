<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

/** What classify() picked. */
final class Classification extends AiData
{
    /** One of the labels given, or null when none fits. */
    public readonly ?string $label;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->label = is_string($data['label'] ?? null) ? $data['label'] : null;
    }
}
