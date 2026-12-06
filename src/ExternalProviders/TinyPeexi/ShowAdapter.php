<?php

namespace Tekkenking\Documan\ExternalProviders\TinyPeexi;

use Tekkenking\TinyPeexi\Facades\TinyPeexi;

class ShowAdapter implements \Tekkenking\Documan\Interface\ExternalShow
{
    /**
     * @param string|null $assetId The upload's asset id, from withAssetId() or the
     *        model cast's asset id column. Needed when the same file was uploaded twice.
     */
    public function externalShow(string $fileSha, int|string|null $size = null, ?string $assetId = null): string
    {
        $width = $this->resolveSize($size);

        //'original', or a size with no width, is the file as uploaded.
        //TinyPeexi 1.x has no originalUrl(); its width-less URL is the closest.
        if ($width <= 0) {
            $client = TinyPeexi::getFacadeRoot();

            return method_exists($client, 'originalUrl')
                ? $client->originalUrl($fileSha, $assetId)
                : tinypeexi($fileSha)->format('webp')->url();
        }

        //TinyPeexi 1.x's helper ignores the asset id.
        return tinypeexi($fileSha, null, $assetId)
            ->resize($width)
            ->format('webp')
            ->url();
    }

    public function resolveSize(int|string|null $size): int
    {
        if (is_string($size)) {
            $size = strtolower($size);
            $sizes = config('documan.defaultImageSizes');
            if (isset($sizes[$size])) {
                return (int) ($sizes[$size]['width'] ?? 1600);
            }
        }

        return (int) $size;
    }
}
