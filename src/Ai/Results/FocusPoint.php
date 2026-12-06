<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

/** The point a crop should keep in view: the picture's subject. */
final class FocusPoint extends AiData
{
    /** From the left, as a fraction of the width (0 to 1). */
    public readonly float $x;

    /** From the top, as a fraction of the height (0 to 1). */
    public readonly float $y;

    /** From the left in pixels of the upright image, from Documan::analyze() only. */
    public readonly ?int $left;

    /** From the top in pixels of the upright image, from Documan::analyze() only. */
    public readonly ?int $top;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->x = is_numeric($data['x'] ?? null) ? (float) $data['x'] : 0.5;
        $this->y = is_numeric($data['y'] ?? null) ? (float) $data['y'] : 0.5;
        $this->left = is_int($data['left'] ?? null) ? $data['left'] : null;
        $this->top = is_int($data['top'] ?? null) ? $data['top'] : null;
    }
}
