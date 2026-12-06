<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

/** One blacked-out area, as fractions of the upright image. */
final class RedactedArea extends AiData
{
    /** What it covers, such as 'card number' or 'faces'. */
    public readonly string $kind;

    public readonly float $x;

    public readonly float $y;

    public readonly float $width;

    public readonly float $height;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->kind = self::text($data, 'kind');
        $this->x = (float) ($data['x'] ?? 0);
        $this->y = (float) ($data['y'] ?? 0);
        $this->width = (float) ($data['width'] ?? 0);
        $this->height = (float) ($data['height'] ?? 0);
    }
}
