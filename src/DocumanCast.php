<?php

declare(strict_types=1);

namespace Tekkenking\Documan;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** @implements CastsAttributes<Documan, mixed> */
class DocumanCast implements CastsAttributes
{
    public string $disk = '';

    public array $sizes = [];

    private bool $is_remote = false;
    private ?string $assetColumn = null;
    private ?string $providerColumn = null;
    private ?string $tenantColumn = null;

    public function __construct(private readonly string $option)
    {
        // How many options
        $options = explode(':', $this->option);

        $disk = $options[0];
        $this->assetColumn = ($options[2] ?? '') ?: null;
        $this->providerColumn = ($options[3] ?? '') ?: null;
        $this->tenantColumn = ($options[4] ?? '') ?: null;

        // Let's check if the setDisk has remote prefix
        if (str_starts_with($disk, 'remote')) {
            // This means it's a remote disk
            $this->is_remote = true;
            $disk = str_replace('remote_', '', $disk);
        }

        $this->setDisk($disk);

        if (isset($options[1])) {
            $this->setSizes(explode('|', $options[1]));
        }

    }

    /**
     * @return void
     */
    private function setDisk($disk)
    {
        $this->disk = $disk;
    }

    /**
     * @return void
     */
    private function setSizes($sizes)
    {
        $this->sizes = $sizes;
    }

    public function get($model, string $key, $value, array $attributes)
    {
        if (! $value) {
            return $value;
        }

        $documan = new Documan;
        if (Str::startsWith($value, 'http')) {
            return $documan->plain($value);
        }

        $doc = $this->chooseDisk($documan);
        if ($this->assetColumn !== null && !empty($attributes[$this->assetColumn])) {
            $doc = $doc->withStorageProvider('tinypeexi', $this->tenantColumn ? ($attributes[$this->tenantColumn] ?? null) : null);
        }

        if ($this->providerColumn !== null) {
            // Legacy values are never rewritten. This classification affects reads only.
            $provider = $attributes[$this->providerColumn] ?? null;
            $provider ??= preg_match('/\A[0-9a-f]{64}\z/i', $value) ? 'tinypeexi' : 'local';
            $doc = $doc->withStorageProvider($provider, $this->tenantColumn ? ($attributes[$this->tenantColumn] ?? null) : null);
        }
        if ($this->assetColumn !== null) {
            $doc = $doc->withAssetId($attributes[$this->assetColumn] ?? null);
        }
        return $doc->show($value);
    }

    private function chooseDisk($documan)
    {
        if ($this->is_remote) {
            $doc = $documan->remoteDisk($this->disk);
        } else {
            $doc = $documan->setDisk($this->disk);
        }

        return $doc;
    }

    public function set($model, string $key, $value, array $attributes)
    {
        if ($value instanceof Documan) {
            return $this->storedValue($key, [
                'base_name' => $value->showFileName(), 'asset_id' => $value->assetId(),
                'provider' => $value->usesExternalAdapter() ? 'tinypeexi' : 'local', 'tenant' => $value->tenant(),
            ], $attributes);
        }

        if ($value instanceof UploadedFile || (is_array($value) && $this->isUploadedFileArray($value))) {
            $documan = $this->chooseDisk(new Documan);
            $documan->sizesInArr($this->sizes);
            $filesArr = $documan->upload_without_request($value);
            if (isset($filesArr['base_name'])) {
                return $this->storedValue($key, $filesArr, $attributes);
            }

            $this->throwException('Oops! Sorry, DocumanCast does not support multiple file uploads! Use the direct method (documan())');
        }

        if (is_string($value) && request()->hasFile($value)) {
            $documan = $this->chooseDisk(new Documan);
            $documan->sizesInArr($this->sizes);
            $filesArr = $documan->upload(request(), $value);
            if (isset($filesArr['base_name'])) {
                return $this->storedValue($key, $filesArr, $attributes);
            }

            $this->throwException('Oops! Sorry, DocumanCast does not support multiple file uploads! Use the direct method (documan())');
        }

        if (is_array($value) && array_key_exists('base_name', $value)) {
            return $this->storedValue($key, $value, $attributes);
        }
        if ($this->assetColumn || $this->providerColumn || $this->tenantColumn) {
            // An unchanged raw filename keeps its saved reference. A replacement clears it.
            if ($value === ($attributes[$key] ?? null)) {
                return [$key => $value];
            }
            return $this->storedValue($key, ['base_name' => $value], $attributes);
        }
        return $value ?? null;
    }

    private function storedValue(string $key, array $receipt, array $attributes): mixed
    {
        $name = $receipt['base_name'];
        if ($name !== null && !is_string($name)) {
            throw new DocumanException('The upload base_name must be a string.');
        }
        if (!$this->assetColumn && !$this->providerColumn && !$this->tenantColumn) {
            return $name;
        }
        $result = [$key => $name];
        $provider = $receipt['provider'] ?? ($name === null ? null : (preg_match('/\A[0-9a-f]{64}\z/i', $name) ? 'tinypeexi' : 'local'));
        if ($provider !== null && !in_array($provider, ['local', 'tinypeexi'], true)) {
            throw new DocumanException('Unsupported upload storage provider.');
        }
        if ($this->assetColumn) { $result[$this->assetColumn] = $receipt['asset_id'] ?? null; }
        if ($this->providerColumn) { $result[$this->providerColumn] = $provider; }
        if ($this->tenantColumn) { $result[$this->tenantColumn] = $receipt['tenant'] ?? null; }
        return $result;
    }

    private function isUploadedFileArray(array $value): bool
    {
        if ($value === []) {
            return false;
        }

        foreach ($value as $file) {
            if (! $file instanceof UploadedFile) {
                return false;
            }
        }

        return true;
    }

    private function getValueExtension($value): string
    {
        return str($value)->afterLast('.')->value;
    }

    private function throwException($msg)
    {
        throw new DocumanException($msg);
    }
}
