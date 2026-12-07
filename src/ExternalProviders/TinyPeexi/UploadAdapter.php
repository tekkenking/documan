<?php

namespace Tekkenking\Documan\ExternalProviders\TinyPeexi;

use Illuminate\Http\UploadedFile;
use Tekkenking\TinyPeexi\Facades\TinyPeexi;

class UploadAdapter implements \Tekkenking\Documan\Interface\ExternalUpload
{
    public function externalUpload(UploadedFile|array $file, array $sizes = []): array|bool
    {
        $assets = TinyPeexi::uploadMany($file);
        if ((new \ReflectionMethod($this, 'forDocuman'))->getDeclaringClass()->getName() !== self::class) {
            return $this->forDocuman($assets);
        }
        return $this->forDocumanWithLinks($assets, $sizes);
    }

    /**
     * Each upload as documan reports it: base_name is the file's sha, as
     * before, and the upload's reference comes with it. TinyPeexi needs the
     * asset_id to tell apart two uploads of the same file, so store it
     * with the sha. With 'defaultReturn' => 'object', these keys are in
     * $result->meta.
     *
     *     ['base_name' => $sha, 'asset_id' => $id, 'tenant' => 'acme', 'status' => 'queued', 'provider' => 'tinypeexi',
     *      'links' => ['original' => 'https://…/original?asset_id=…', 'medium' => 'https://…/w800.webp?asset_id=…']]
     *
     * links has the original and each size asked for, as $result->link('medium')
     * gives them. A size's URL works at once: until TinyPeexi has made it, it
     * serves a smaller ready size or the original. TinyPeexi 1.x gives no links.
     *
     * One file gives one entry, several a list of them.
     *
     * @param array<int, object> $assets TinyPeexi AssetDto objects
     * @param array<string, array{width: int, height: int|null}> $sizes The sizes asked for
     */
    public function forDocuman(array $assets): string|array
    {
        return $this->forDocumanWithLinks($assets);
    }

    public function forDocumanWithLinks(array $assets, array $sizes = []): string|array
    {
        $entries = array_map(fn (object $asset) => $this->entry($asset, $sizes), array_values($assets));

        return count($entries) === 1 ? $entries[0] : $entries;
    }

    /**
     * Read with ??, so TinyPeexi 1.x, whose assets carry only the sha, still works.
     *
     * @return array<string, string>
     */
    private function entry(object $asset, array $sizes): array
    {
        return array_filter([
            'base_name' => $asset->sha,
            'asset_id' => $asset->id ?? null,
            'tenant' => $asset->tenant ?? null,
            'status' => $asset->status ?? null,
            'provider' => 'tinypeexi',
            'links' => $this->links($asset, $sizes),
        ], fn ($value) => $value !== null);
    }

    /**
     * The original's URL and each size's, or null on TinyPeexi 1.x, which
     * can't name the original.
     *
     * @param array<string, array{width: int, height: int|null}> $sizes
     * @return array<string, string>|null
     */
    private function links(object $asset, array $sizes): ?array
    {
        $client = class_exists(TinyPeexi::class) ? TinyPeexi::getFacadeRoot() : null;
        if (!is_object($client) || !method_exists($client, 'originalUrl')) {
            return null;
        }

        $links = ['original' => $client->deliveryUrl($asset->sha, 'original', $asset->id ?? null, [], $asset->tenant ?? null)];
        foreach ($sizes as $name => $size) {
            $width = (int) ($size['width'] ?? 0);
            if ($name !== 'original' && $width > 0) {
                $links[$name] = $client->deliveryUrl($asset->sha, "w{$width}.webp", $asset->id ?? null, [], $asset->tenant ?? null);
            }
        }

        return $links;
    }
}
