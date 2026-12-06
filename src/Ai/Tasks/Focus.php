<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

/**
 * The point an image is about, such as a face or a product, so cropped
 * sizes keep it in view. Asked automatically while AI is on and a chosen
 * size crops.
 */
final class Focus implements AiTask
{
    public function name(): string
    {
        return 'focus';
    }

    public function instructions(): string
    {
        return "focus: the point a square crop of the image should be centred on to keep its main subject in view, "
            ."such as a face, a person, a product or the centre of a scene. 'x' is how far across from the left "
            ."edge, 'y' how far down from the top edge, each from 0 to 1.";
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['x' => ['type' => 'number'], 'y' => ['type' => 'number']],
            'required' => ['x', 'y'],
            'additionalProperties' => false,
        ];
    }

    public function result(array $answer): array
    {
        return ['x' => self::fraction($answer['x'] ?? null), 'y' => self::fraction($answer['y'] ?? null)];
    }

    public function example(): array
    {
        return ['x' => 0.5, 'y' => 0.5];
    }

    /** A number from 0 to 1, or the middle when the answer is not one. */
    private static function fraction(mixed $value): float
    {
        return is_numeric($value) ? round(min(1.0, max(0.0, (float) $value)), 3) : 0.5;
    }
}
