<?php

namespace Tekkenking\Documan\ExternalProviders\TinyPeexi;

use Tekkenking\TinyPeexi\Facades\TinyPeexi;

class ShowAdapter implements \Tekkenking\Documan\Interface\ExternalShow
{
    // Keep the legacy signature so existing subclasses still load.
    public function externalShow(string $fileSha, int|string|null $size = null): string
    {
        return $this->externalShowReference($fileSha, $size);
    }

    public function externalShowReference(string $fileSha, int|string|null $size = null, ?string $assetId = null, ?string $tenant = null): string
    {
        $client = TinyPeexi::getFacadeRoot();
        if (!method_exists($client, 'deliveryUrl')) {
            if ($assetId !== null || $tenant !== null) {
                throw new \Tekkenking\Documan\DocumanException('Upgrade TinyPeexi to use selected ownership references.');
            }
            $builder = tinypeexi($fileSha);
            return $size === null || $size === 'original'
                ? $builder->url()
                : $builder->resize($this->resolveSize($size))->format('webp')->url();
        }
        if ($size === null || $size === 'original') {
            return $client->deliveryUrl($fileSha, 'original', $assetId, [], $tenant);
        }
        $width = $this->resolveSize($size);
        if ($width <= 0) {
            throw new \Tekkenking\Documan\DocumanException('A positive image width is required.');
        }
        return $client->deliveryUrl($fileSha, "w{$width}.webp", $assetId, [], $tenant);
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
