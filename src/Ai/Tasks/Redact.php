<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

use Tekkenking\Documan\DocumanException;

/**
 * Where the sensitive parts of an image are, such as a card number or a
 * signature, so a copy can be stored with them blacked out. Best effort:
 * a box the model misses is not covered.
 */
final class Redact implements AiTask, NeedsDetail
{
    private const MAX_KINDS = 10;

    /** @var list<string> */
    private array $kinds;

    /**
     * @param array<int, string> $kinds What to black out, in plain words, such as 'card number' or 'faces'.
     */
    public function __construct(array $kinds)
    {
        $kinds = array_values(array_unique(array_map(fn ($kind) => trim((string) $kind), $kinds)));
        if ($kinds === [] || in_array('', $kinds, true) || count($kinds) > self::MAX_KINDS) {
            throw new DocumanException('redact() needs one to '.self::MAX_KINDS.' things to black out, such as [\'card number\', \'signature\'].');
        }

        $this->kinds = $kinds;
    }

    /**
     * @return list<string>
     */
    public function kinds(): array
    {
        return $this->kinds;
    }

    public function name(): string
    {
        return 'redact';
    }

    public function instructions(): string
    {
        return 'redact: list every area of the image showing any of these: '
            .json_encode($this->kinds, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            .". Give each area's 'kind' from that list, and its box: 'x' and 'y' are its top-left corner, 'width' "
            ."and 'height' its size, all as fractions of the image's width and height, from 0 to 1. Cover the "
            .'whole of each area, with a little margin, and list every one, even small or partly hidden ones.';
    }

    public function schema(): array
    {
        $box = [
            'type' => 'object',
            'properties' => [
                'kind' => ['type' => 'string', 'enum' => $this->kinds],
                'x' => ['type' => 'number'],
                'y' => ['type' => 'number'],
                'width' => ['type' => 'number'],
                'height' => ['type' => 'number'],
            ],
            'required' => ['kind', 'x', 'y', 'width', 'height'],
            'additionalProperties' => false,
        ];

        return [
            'type' => 'object',
            'properties' => ['areas' => ['type' => 'array', 'items' => $box]],
            'required' => ['areas'],
            'additionalProperties' => false,
        ];
    }

    public function result(array $answer): array
    {
        $areas = [];
        foreach ((array) ($answer['areas'] ?? []) as $area) {
            $box = self::box((array) $area);
            if ($box !== null) {
                $areas[] = $box;
            }
        }

        return ['areas' => $areas];
    }

    public function example(): array
    {
        return ['areas' => []];
    }

    /**
     * A box kept inside the image, or null when it isn't one.
     *
     * @param array<string, mixed> $area
     * @return array{kind: string, x: float, y: float, width: float, height: float}|null
     */
    private static function box(array $area): ?array
    {
        foreach (['x', 'y', 'width', 'height'] as $key) {
            if (!is_numeric($area[$key] ?? null)) {
                return null;
            }
        }

        $x = min(1.0, max(0.0, (float) $area['x']));
        $y = min(1.0, max(0.0, (float) $area['y']));
        $width = min(1.0 - $x, max(0.0, (float) $area['width']));
        $height = min(1.0 - $y, max(0.0, (float) $area['height']));

        return $width > 0 && $height > 0
            ? ['kind' => (string) ($area['kind'] ?? ''), 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height]
            : null;
    }
}
