<?php

declare(strict_types=1);

namespace Tekkenking\Documan;

/**
 * One stored version of an uploaded image: a size in one format.
 */
final class Copy
{
    public function __construct(
        /** 'original', 'medium', or any size's name. */
        public readonly string $size,
        /** 'jpg', 'png', 'webp', 'avif' and so on. */
        public readonly string $format,
        /** The file name on the disk. */
        public readonly string $name,
        /** Its URL, or null when links aren't returned. */
        public readonly ?string $link,
    ) {
    }
}
