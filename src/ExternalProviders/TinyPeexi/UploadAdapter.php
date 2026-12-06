<?php

namespace Tekkenking\Documan\ExternalProviders\TinyPeexi;

use Illuminate\Http\UploadedFile;
use Tekkenking\TinyPeexi\Facades\TinyPeexi;

class UploadAdapter implements \Tekkenking\Documan\Interface\ExternalUpload
{
    public function externalUpload(UploadedFile|array $file, array $sizes = []): array|bool
    {
        return $this->forDocuman(TinyPeexi::uploadMany($file));
    }

    /**
     * Each upload as documan reports it: base_name is the file's sha, as
     * before, and the upload's reference comes with it. TinyPeexi needs the
     * asset_id to tell apart two uploads of the same file, so store it
     * with the sha. With 'defaultReturn' => 'object', these keys are in
     * $result->meta.
     *
     *     ['base_name' => $sha, 'asset_id' => $id, 'tenant' => 'acme', 'status' => 'queued', 'provider' => 'tinypeexi']
     *
     * One file gives one entry, several a list of them.
     *
     * @param array<int, object> $assets TinyPeexi AssetDto objects
     */
    public function forDocuman(array $assets): string|array
    {
        $entries = array_map(fn (object $asset) => $this->entry($asset), array_values($assets));

        return count($entries) === 1 ? $entries[0] : $entries;
    }

    /**
     * Read with ??, so TinyPeexi 1.x, whose assets carry only the sha, still works.
     *
     * @return array<string, string>
     */
    private function entry(object $asset): array
    {
        return array_filter([
            'base_name' => $asset->sha,
            'asset_id' => $asset->id ?? null,
            'tenant' => $asset->tenant ?? null,
            'status' => $asset->status ?? null,
            'provider' => 'tinypeexi',
        ], fn ($value) => $value !== null);
    }
}
