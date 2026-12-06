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
 *     $result->baseName;                    // 'AbCdEfGhIj.jpg': store this
 *     $result->link('medium');              // the medium size's URL
 *     $result->link('medium', 'avif');      // its AVIF copy's, or the size's when none was made
 *     $result->copies()->hasFormat('avif'); // every stored version: sizes and copies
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

    /** @var array<string, array<string, string>> Each size's WebP and AVIF copies, by size and format. */
    private readonly array $copyNames;

    /** @var array<string, array<string, string|null>> The copies' URLs, when links are returned. */
    private readonly array $copyLinks;

    /** What the image looks like, to spot a duplicate. Null for a document. */
    public readonly ?string $fingerprint;

    /** What the AI answered, or null when nothing was asked. */
    public readonly ?AiResult $ai;

    /** @var array<string, mixed> Every other key in the result, such as what an external adapter adds. */
    public readonly array $meta;

    /** The keys documan itself puts in a result. */
    private const KNOWN = ['fileType', 'base_name', 'variations', 'links', 'paths', 'link', 'path', 'copies', 'copy_links', 'fingerprint', 'ai'];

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
        $this->copyNames = self::listOf($data, 'copies');
        $this->copyLinks = self::listOf($data, 'copy_links');
        $this->fingerprint = is_string($data['fingerprint'] ?? null) ? $data['fingerprint'] : null;
        $this->ai = ($data['ai'] ?? null) instanceof AiResult ? $data['ai'] : null;
        $this->meta = array_diff_key($data, array_flip(self::KNOWN));
    }

    /**
     * A size's URL: link('medium'), or the original's with no size. Null
     * when links aren't returned or the size wasn't made.
     *
     * With a format, that version of the size: link('medium', 'avif'), or
     * the first made of a list, link('medium', ['avif', 'webp']). When none
     * was made, copyFallback in the config decides: the size's own URL
     * (the default), or a DocumanException.
     *
     * @param string|list<string>|null $format
     */
    public function link(string $size = 'original', string|array|null $format = null): ?string
    {
        if ($format === null || !isset($this->links[$size])) {
            return $this->links[$size] ?? null;
        }

        $versions = $this->copies()->size($size);
        foreach ((array) $format as $one) {
            $version = $versions->format((string) $one)->first();
            if ($version !== null) {
                return $version->link;
            }
        }

        if (!(bool) config('documan.copyFallback', true)) {
            throw new DocumanException("The {$size} size has no ".implode(' or ', (array) $format).' version. Copies are made only in webp and avif, when outputWebp or outputAvif is on at upload. With copyFallback on, the size is shown instead.');
        }

        return $this->links[$size];
    }

    /**
     * Every version of the image that was stored: the original, each size
     * in the stored format, and each size's WebP and AVIF copies.
     *
     *     foreach ($result->copies() as $copy) {
     *         $copy->size; $copy->format; $copy->name; $copy->link;
     *     }
     */
    public function copies(): Copies
    {
        //A document has no sizes: only the file itself.
        $sizes = $this->variations ?: ($this->baseName !== '' ? ['original' => $this->baseName] : []);

        $copies = [];
        foreach ($sizes as $size => $name) {
            $size = (string) $size;
            $copies[] = new Copy($size, FileTypes::format(pathinfo($name, PATHINFO_EXTENSION)), $name, $this->links[$size] ?? null);
            foreach ($this->copyNames[$size] ?? [] as $format => $copyName) {
                $copies[] = new Copy($size, (string) $format, $copyName, $this->copyLinks[$size][$format] ?? null);
            }
        }

        return new Copies($copies);
    }

    /**
     * A size's local path, when paths are returned.
     */
    public function path(string $size = 'original'): ?string
    {
        return $this->paths[$size] ?? null;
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
