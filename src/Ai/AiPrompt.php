<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

/**
 * Everything a driver sends for one image: the rules, what to do, the
 * image, and the JSON shape the answer must follow.
 */
final class AiPrompt
{
    /**
     * @param array<string, mixed> $schema A JSON schema for the answer.
     */
    public function __construct(
        public readonly string $system,
        public readonly string $instructions,
        public readonly string $image,
        public readonly string $mediaType,
        public readonly array $schema,
    ) {
    }

    public function imageBase64(): string
    {
        return base64_encode($this->image);
    }
}
