<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

use Illuminate\Contracts\Support\Arrayable;
use LogicException;

/**
 * An AI answer as an object, with typed properties, that still reads like
 * the array it came from: $result->describe->alt and
 * $result['describe']['alt'] give the same text. Read-only.
 *
 * @implements \ArrayAccess<string, mixed>
 * @implements Arrayable<string, mixed>
 */
abstract class AiData implements \ArrayAccess, Arrayable, \JsonSerializable
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(protected readonly array $data)
    {
    }

    /**
     * A value by its key, with dots for nested keys: get('describe.alt').
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->data, $key, $default);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->data;
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->data[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->data[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException('documan AI results are read-only.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException('documan AI results are read-only.');
    }

    /**
     * @param array<string, mixed> $data
     */
    protected static function text(array $data, string $key): string
    {
        return is_scalar($data[$key] ?? null) ? (string) $data[$key] : '';
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    protected static function strings(array $data, string $key): array
    {
        return array_values(array_map('strval', array_filter((array) ($data[$key] ?? []), 'is_scalar')));
    }
}
