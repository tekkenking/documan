<?php

declare(strict_types=1);

namespace Tekkenking\Documan;

use Illuminate\Contracts\Support\Arrayable;
use LogicException;
use Tekkenking\Documan\Ai\Results\AiResult;

/**
 * One stored file, as upload() returns it with 'defaultReturn' => 'object':
 * typed, read-only properties that still read like the array the other
 * modes return, so $result->baseName and $result['base_name'] are the same.
 *
 *     $result->baseName;                   // 'AbCdEfGhIj.jpg': store this
 *     $result->link('medium');             // the medium size's URL
 *     $result->copyLink('medium', 'avif'); // its AVIF copy's URL
 *     $result->ai?->describe->alt;
 *
 * @implements \ArrayAccess<string, mixed>
 * @implements Arrayable<string, mixed>
 */
final class UploadResult implements \ArrayAccess, Arrayable, \JsonSerializable
{
    /** 'image', 'pdf', 'document', 'excel', 'powerpoint' or 'others'. */
    public readonly string $fileType;

    /** The stored file's name. Store this, never a link. */
    public readonly string $baseName;

    /** @var array<string, string> Each size's file name, 'original' included. Empty for a document. */
    public readonly array $variations;

    /** @var array<string, string|null> Each size's URL, when links are returned. */
    public readonly array $links;

    /** @var array<string, string|null> Each size's local path, when paths are returned. */
    public readonly array $paths;

    /** @var array<string, array<string, string>> Each size's WebP and AVIF copies: ['medium' => ['avif' => 'medium_x.avif']]. */
    public readonly array $copies;

    /** @var array<string, array<string, string|null>> The copies' URLs, when links are returned. */
    public readonly array $copyLinks;

    /** What the image looks like, to spot a duplicate. Null for a document. */
    public readonly ?string $fingerprint;

    /** What the AI answered, or null when nothing was asked. */
    public readonly ?AiResult $ai;

    /**
     * @param array<string, mixed> $data One file's result, as the array modes give it.
     */
    public function __construct(private readonly array $data)
    {
        $this->fileType = (string) ($data['fileType'] ?? '');
        $this->baseName = (string) ($data['base_name'] ?? '');
        $this->variations = self::listOf($data, 'variations');
        //A document has one link and one path, not one per size.
        $this->links = self::listOf($data, 'links') ?: (array_key_exists('link', $data) ? ['original' => $data['link']] : []);
        $this->paths = self::listOf($data, 'paths') ?: (array_key_exists('path', $data) ? ['original' => $data['path']] : []);
        $this->copies = self::listOf($data, 'copies');
        $this->copyLinks = self::listOf($data, 'copy_links');
        $this->fingerprint = is_string($data['fingerprint'] ?? null) ? $data['fingerprint'] : null;
        $this->ai = ($data['ai'] ?? null) instanceof AiResult ? $data['ai'] : null;
    }

    /**
     * A size's URL: link('medium'), or the original's with no size. Null
     * when links aren't returned or the size wasn't made.
     */
    public function link(string $size = 'original'): ?string
    {
        return $this->links[$size] ?? null;
    }

    /**
     * A size's local path, when paths are returned.
     */
    public function path(string $size = 'original'): ?string
    {
        return $this->paths[$size] ?? null;
    }

    /**
     * The URL of a size's copy: copyLink('medium', 'avif'). Null when that
     * copy wasn't made, or links aren't returned.
     */
    public function copyLink(string $size, string $format): ?string
    {
        return $this->copyLinks[$size][strtolower($format)] ?? null;
    }

    /**
     * A value by its key in the array form, with dots for nested keys:
     * get('copies.medium.avif').
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->data, $key, $default);
    }

    /**
     * The array the other modes return.
     *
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
        throw new LogicException('documan upload results are read-only.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException('documan upload results are read-only.');
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function listOf(array $data, string $key): array
    {
        return is_array($data[$key] ?? null) ? $data[$key] : [];
    }
}
