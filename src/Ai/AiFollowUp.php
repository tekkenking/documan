<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Tekkenking\Documan\ImageResizer;

/**
 * What is done with the AI's answer once the file is stored: the
 * blacked-out copy for redact(), and, after a background answer, cropped
 * sizes cut again around the focus point.
 */
final class AiFollowUp
{
    public const REDACTED_PREFIX = 'redacted_';

    public function __construct(private string $disk, private string $visibility = 'public')
    {
    }

    /**
     * @param array<string, mixed> $result The AI's answer, as the upload's ['ai'] holds it.
     * @param string $path A local copy of the stored file.
     * @param array<string, array{width: int, height: int, crop?: bool}> $cropSizes Stored name => size, to cut again.
     * @return array<string, mixed> The answer, with the redacted copy's name added.
     */
    public function apply(array $result, string $path, string $baseName, array $cropSizes = []): array
    {
        if (isset($result['redact']) && is_array($result['redact'])) {
            $result['redact']['file'] = $this->redact($path, $baseName, (array) ($result['redact']['areas'] ?? []));
        }

        $focus = $result['focus'] ?? null;
        if (is_array($focus) && !PdfForAi::isPdf($path)) {
            foreach ($cropSizes as $target => $size) {
                (new ImageResizer($this->disk, $this->visibility))
                    ->cropAround((float) $focus['x'], (float) $focus['y'])
                    ->resizeAndPreserveExif($path, $target, $size['width'], $size['height']);
            }
        }

        return $result;
    }

    /**
     * The name of the blacked-out copy, or null for a PDF, which can't be redacted.
     *
     * @param array<int, array{x: float, y: float, width: float, height: float}> $areas
     */
    private function redact(string $path, string $baseName, array $areas): ?string
    {
        if (PdfForAi::isPdf($path)) {
            return null;
        }

        $target = self::REDACTED_PREFIX.$baseName;
        $padding = (float) config('documan.ai.features.redact.padding', 0.02);
        (new Redactor($this->disk, $this->visibility))->store($path, $target, $areas, $padding);

        return $target;
    }
}
