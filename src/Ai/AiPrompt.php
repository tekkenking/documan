<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

/**
 * Everything a driver sends for one file: the rules, what to do, the image
 * or PDF, and the JSON shape the answer must follow.
 */
final class AiPrompt
{
    public const PDF = 'application/pdf';

    /**
     * @param string $image The file's bytes: a JPEG, or a PDF when $mediaType is AiPrompt::PDF.
     * @param array<string, mixed> $schema A JSON schema for the answer.
     * @param array<string, mixed> $examples A passing answer per task, for Documan::fakeAi(). Never sent.
     */
    public function __construct(
        public readonly string $system,
        public readonly string $instructions,
        public readonly string $image,
        public readonly string $mediaType,
        public readonly array $schema,
        public readonly array $examples = [],
    ) {
    }

    public function imageBase64(): string
    {
        return base64_encode($this->image);
    }

    /** True when the file is a PDF rather than an image. */
    public function isDocument(): bool
    {
        return $this->mediaType === self::PDF;
    }
}
