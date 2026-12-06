<?php

declare(strict_types=1);

namespace Tekkenking\Documan;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait ReadDocuman
{
    /**
     * @return $this|Documan|mixed|string|void
     */
    public function __call($method, $args)
    {
        // Special case: custom(width, height) — works in both upload and show mode
        if ($method === 'custom') {
            if ($this->showFile) {
                return $this->getDocBySize($args[0] ?? 'custom', $args);
            }
            if (count($args) >= 2) {
                $customSize = ['width' => $args[0], 'height' => $args[1]];
                $customSize = $this->validateSizeDefinition('custom', $customSize);
                $this->defaultSizes['custom'] = $customSize;
                $this->chosenSizes['custom'] = $customSize;
            }
            return $this;
        }

        if ($method === 'original' && $this->showFile) {
            return $this->getDocBySize('original', $args);
        }

        if (isset($this->defaultSizes[$method])) {
            if (!$this->showFile) {
                // Upload mode: register the size to process
                $this->chosenSizes[$method] = $this->defaultSizes[$method];
                return $this;
            }

            return $this->getDocBySize($method, $args);
        }

        throw new DocumanException($method . ' method call is not allowed in documan');
    }

    private function buildShow($size, $fileName, $onlyFileName): Documan
    {
        $this->arrFilesToShow[] = $this->resolveShowValue(is_int($size) ? $size : (string) $size, (string) $fileName, (bool) $onlyFileName);

        return $this;
    }

    /**
     * The URL, or the file name when $onlyFileName is set, of one size.
     *
     * An external adapter is given the size as the caller gave it, so
     * custom(300) reaches it as the integer 300 and not the string '300'.
     */
    private function resolveShowValue(int|string $size, string $fileName, bool $onlyFileName): string
    {
        if ($this->config['externalAdapter']['enabled']) {
            $adapterClass = $this->config['externalAdapter']['adapter']['show'];

            //An adapter that doesn't take an asset id ignores the third argument.
            return (string) (new $adapterClass)->externalShow($fileName, $size, $this->showAssetId);
        }

        $size = (string) $size;

        $this->assertSafeStorageFileName($fileName);
        $this->assertSafeStorageFileName($size);
        $fileNameBySize = $size.'_'.$fileName;

        if ($this->remoteHost) {
            return $this->remoteHost.'/'.$this->showCandidates($fileNameBySize, $fileName)[0];
        }

        $this->isDiskSet();
        $disk = $this->getDisk();

        if ($this->isLocalDisk($disk)) {
            //The original is stored without a prefix, and so are files
            //from before sizes were prefixed.
            $stored = $this->firstStored($disk, $this->showCandidates($fileNameBySize, $fileName), $fileName);

            return $this->localFileUrl($onlyFileName, $this->getFileSystemDisk($disk), $stored);
        }

        $fileNameBySize = $this->remoteFileName($disk, $fileNameBySize, $fileName);

        return $onlyFileName ? $fileNameBySize : $this->remoteUrl($disk, $fileNameBySize);
    }

    /**
     * The name to serve from a remote disk.
     *
     * Checking that the variant exists costs one request to the storage
     * provider per image shown. 'verifyVariantExists' => false skips it and
     * trusts the name, which suits a page listing many images.
     */
    private function remoteFileName(string $disk, string $fileNameBySize, string $fileName): string
    {
        $candidates = $this->showCandidates($fileNameBySize, $fileName);

        if (!($this->config['verifyVariantExists'] ?? true)) {
            if (!str_starts_with($fileNameBySize, 'original_')) {
                return $candidates[0];
            }

            //The original carries no prefix and has no copies, so its name
            //is known without asking.
            return $this->wantsCopy($fileName) && !$this->copyFallback() ? throw self::noCopy($candidates[0]) : $fileName;
        }

        return $this->firstStored($disk, $candidates, $fileName);
    }

    /**
     * The names to try, best first: each format as() asked for, in order
     * (the size itself for the file's own format), then the size, then the
     * original.
     *
     * @return list<string>
     */
    private function showCandidates(string $fileNameBySize, string $fileName): array
    {
        if ($this->asFormats === []) {
            return array_values(array_unique([$fileNameBySize, $fileName]));
        }

        $own = FileTypes::format(pathinfo($fileName, PATHINFO_EXTENSION));
        $names = array_map(
            fn (string $format) => $format === $own ? $fileNameBySize : ImageResizer::copyName($fileNameBySize, $format),
            $this->asFormats
        );
        if (!$this->wantsCopy($fileName) || $this->copyFallback()) {
            array_push($names, $fileNameBySize, $fileName);
        }

        return array_values(array_unique($names));
    }

    /**
     * Whether as() asked only for formats other than the file's own.
     */
    private function wantsCopy(string $fileName): bool
    {
        return $this->asFormats !== []
            && !in_array(FileTypes::format(pathinfo($fileName, PATHINFO_EXTENSION)), $this->asFormats, true);
    }

    private function copyFallback(): bool
    {
        return (bool) ($this->config['copyFallback'] ?? true);
    }

    private static function noCopy(string $copyName): DocumanException
    {
        $setting = ImageResizer::COPY_SETTINGS[strtolower(pathinfo($copyName, PATHINFO_EXTENSION))] ?? null;
        $how = $setting !== null
            ? "Turn {$setting} on before uploading."
            : 'documan makes copies only in '.implode(' and ', array_keys(ImageResizer::COPY_SETTINGS)).'.';

        return new DocumanException("{$copyName} is not stored. {$how} With copyFallback on, the size is shown instead.");
    }

    /**
     * The first of $candidates on the disk. The original is taken on trust,
     * as it always has been.
     *
     * @param list<string> $candidates
     */
    private function firstStored(string $disk, array $candidates, string $fileName): string
    {
        foreach ($candidates as $name) {
            if ($name === $fileName || Storage::disk($disk)->exists($name)) {
                return $name;
            }
        }

        if ($this->wantsCopy($fileName) && !$this->copyFallback()) {
            throw self::noCopy($candidates[0]);
        }

        return $fileName;
    }

    /**
     * A public URL, or a signed temporary one when the files are private.
     */
    private function remoteUrl(string $disk, string $fileName): string
    {
        $storage = $this->urlDisk($disk);

        if ($this->getVisibility() !== 'private') {
            return $storage->url($fileName);
        }

        try {
            $expiry = $this->config['s3_url_expiry'] ?? 1440;

            return $storage->temporaryUrl($fileName, now()->addMinutes($expiry));
        } catch (\Exception $e) {
            //Not every driver can sign a URL; fall back to the plain one.
            logger()->warning('Documan: Failed to generate temporary URL for private file', [
                'disk' => $disk,
                'file' => $fileName,
                'error' => $e->getMessage(),
            ]);

            return $storage->url($fileName);
        }
    }

    /**
     * Showing a file: show a size's copy in another format, such as the
     * .avif made when outputAvif was on at upload. Given a list, the first
     * that exists. A private file gets a link signed for the copy. With no
     * such copy, copyFallback in the config decides: the size itself (the
     * default), or an exception.
     *
     *     $documan->show('abc.jpg')->as('avif')->medium()->first();
     *     $user->avatar->as(['avif', 'webp'])->medium;
     *
     * Uploading: store the original and every size in this format, one of
     * jpg, png, webp or avif: documan()->as('webp')->medium()->upload(...).
     *
     * Returns a copy of this object, so the one it was called on is unchanged.
     *
     * @param string|list<string> $format
     */
    public function as(string|array $format): static
    {
        $formats = [];
        foreach ((array) $format as $one) {
            $one = FileTypes::format((string) $one);
            if (preg_match('/^[a-z0-9]{1,10}$/', $one) !== 1) {
                throw new DocumanException("as() takes a format such as 'avif' or 'webp', not '{$one}'.");
            }
            $formats[] = $one;
        }
        if ($formats === []) {
            throw new DocumanException("as() needs a format, such as 'avif' or 'webp'.");
        }

        $copy = clone $this;
        $copy->asFormats = array_values(array_unique($formats));

        return $copy;
    }

    /**
     * The upload this file came from, for an external adapter such as
     * TinyPeexi's: two uploads of the same file share a name, and this
     * says which one is meant. The model cast sets it from its asset id
     * column. Returns a copy of this object.
     *
     *     documan()->show($sha)->withAssetId($assetId)->medium();
     */
    public function withAssetId(?string $assetId): static
    {
        $copy = clone $this;
        $copy->showAssetId = $assetId !== '' ? $assetId : null;

        return $copy;
    }

    /**
     * The upload reference set by withAssetId(), or null.
     */
    public function assetId(): ?string
    {
        return $this->showAssetId;
    }

    public function show(string $showFile, bool $onlyFileName = false): static
    {
        $this->showFile = $showFile;
        $this->onlyFileName = $onlyFileName;

        return $this;
    }

    public function showFileName(): ?string
    {
        return $this->showFile;
    }

    /**
     * @return mixed|string
     */
    public function first(): mixed
    {
        if (count($this->arrFilesToShow) > 0) {
            return $this->arrFilesToShow[0];
        }

        return '';
    }

    public function get(): Collection
    {
        return collect($this->arrFilesToShow);
    }

    public function getExtension(): string
    {
        if (!$this->showFile) {
            return '';
        }
        return pathinfo($this->showFile, PATHINFO_EXTENSION);
    }

    public function getType(): string
    {
        $ext = strtolower($this->getExtension());
        $map = [
            'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'gif' => 'image', 'webp' => 'image', 'avif' => 'image',
            'pdf' => 'pdf',
            'doc' => 'document', 'docx' => 'document',
            'xls' => 'excel', 'xlsx' => 'excel', 'csv' => 'excel',
            'ppt' => 'powerpoint', 'pptx' => 'powerpoint',
        ];
        return $map[$ext] ?? 'other';
    }

    public function mimeType(): string
    {
        $ext = strtolower($this->getExtension());
        $map = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'csv' => 'text/csv',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        ];
        return $map[$ext] ?? 'application/octet-stream';
    }

    /**
     * Resolve the "local" path/URL for a given size variant.
     *
     * For local disks this returns an actual filesystem path (existing
     * behaviour, unchanged). For remote/S3-compatible disks (e.g.
     * DigitalOcean Spaces) there is no local filesystem path — instead the
     * disk's public URL is returned via Storage::disk($disk)->url(), or a
     * temporary signed URL if the file is private.
     */
    public function localPath(string|int $size): string
    {
        if (Str::startsWith($this->showFile, 'http')) {
            return $this->showFile;
        }

        $this->isDiskSet();
        $this->assertSafeStorageFileName($this->showFile ?? '');
        $this->assertSafeStorageFileName((string) $size);
        $fileName = $size.'_'.$this->showFile;
        $disk = $this->getDisk();

        if (!$this->isLocalDisk($disk)) {
            return $this->remoteUrl($disk, $this->remoteFileName($disk, $fileName, (string) $this->showFile));
        }

        //The size's copy first when as() asked for one, then the size, then the original.
        $stored = $this->firstStored($disk, $this->showCandidates($fileName, (string) $this->showFile), (string) $this->showFile);

        return $this->getFileSystemDisk($disk)['root'].'/'.$stored;
    }


}
