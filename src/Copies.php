<?php

declare(strict_types=1);

namespace Tekkenking\Documan;

/**
 * Every stored version of an uploaded image, from $result->copies():
 *
 *     foreach ($result->copies() as $copy) { ... }
 *     $result->copies()->hasFormat('avif');
 *     $result->copies()->size('medium')->hasFormat('avif');
 *
 * @implements \IteratorAggregate<int, Copy>
 */
final class Copies implements \IteratorAggregate, \Countable
{
    /**
     * @param list<Copy> $copies
     */
    public function __construct(private readonly array $copies)
    {
    }

    /** Whether any version is in this format: hasFormat('avif'). */
    public function hasFormat(string $format): bool
    {
        return $this->format($format)->count() > 0;
    }

    /**
     * Whether every one of these formats has a version: hasFormats(['avif', 'png']).
     *
     * @param list<string> $formats
     */
    public function hasFormats(array $formats): bool
    {
        return array_filter($formats, fn ($format) => !$this->hasFormat((string) $format)) === [];
    }

    /** Whether this size has any version: hasSize('medium'). */
    public function hasSize(string $size): bool
    {
        return $this->size($size)->count() > 0;
    }

    /**
     * Whether every one of these sizes has a version: hasSizes(['medium', 'large']).
     *
     * @param list<string> $sizes
     */
    public function hasSizes(array $sizes): bool
    {
        return array_filter($sizes, fn ($size) => !$this->hasSize((string) $size)) === [];
    }

    /** Only this size's versions: size('medium'). */
    public function size(string $size): self
    {
        return new self(array_values(array_filter($this->copies, fn (Copy $copy) => $copy->size === $size)));
    }

    /** Only the versions in this format: format('avif'). 'jpeg' and 'jpg' are the same. */
    public function format(string $format): self
    {
        $format = FileTypes::format($format);

        return new self(array_values(array_filter($this->copies, fn (Copy $copy) => $copy->format === $format)));
    }

    public function first(): ?Copy
    {
        return $this->copies[0] ?? null;
    }

    public function isEmpty(): bool
    {
        return $this->copies === [];
    }

    public function count(): int
    {
        return count($this->copies);
    }

    /**
     * @return list<Copy>
     */
    public function all(): array
    {
        return $this->copies;
    }

    /**
     * @return \ArrayIterator<int, Copy>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->copies);
    }
}
