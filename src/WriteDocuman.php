<?php

namespace Tekkenking\Documan;

use Illuminate\Http\UploadedFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tekkenking\Documan\Ai\AiFollowUp;
use Tekkenking\Documan\Ai\Results\AiResult;
use Tekkenking\Documan\Metadata\MetadataStripper;

trait WriteDocuman
{
    public mixed $formFile = null;

    /**
     * The metadata mode set on this call: a mode, false to keep everything,
     * or null to follow the config.
     */
    private string|false|null $stripMetadataMode = null;

    /**
     * Every file this upload call has put on the disk so far, so a failure
     * part-way through can take them back off.
     *
     * @var array<int, string>
     */
    private array $writtenFiles = [];

    public function plain($value): static
    {
        $this->showFile = $value;

        return $this;
    }

    /**
     * @return array
     */
    public function upload(Request $request, string $inputName): array|DocumanCollections|DocumanSingle|UploadResult
    {
        if (!$request->hasFile($inputName)) {
            throw new DocumanException("No file found for input '{$inputName}'.");
        }

        $file = $request->file($inputName);
        $this->assertUploadLimits($file);

        $externalUploadResponse = $this->useExternalUploader($file);
        if ($externalUploadResponse) {
            return $externalUploadResponse;
        }

        return $this->upload_without_request($file);
    }

    private function useExternalUploader($file)
    {
        if ($this->config['externalAdapter']['enabled']) {
            // Your external uploader logic here
            $adapterClass = $this->config['externalAdapter']['adapter']['upload'];
            $adapter = new $adapterClass;

            //The sizes asked for, as name => ['width' => ..., 'height' => ...], so the
            //adapter can report a link for each.
            return $adapter->externalUpload($file, $this->chosenSizes);
        }

        return false;
    }

    /**
     * @return array|DocumanCollections|DocumanSingle|UploadResult With 'defaultReturn' => 'object',
     *         an UploadResult, or a list of them for several files.
     */
    public function upload_without_request($file): array|DocumanCollections|DocumanSingle|UploadResult
    {
        $this->assertUploadLimits($file);

        $externalUploadResponse = $this->useExternalUploader($file);
        if ($externalUploadResponse) {
            //In object mode an adapter's result is typed too; keys documan
            //doesn't know are kept in ->meta.
            return is_array($externalUploadResponse) && ($this->config['defaultReturn'] ?? 'array') === 'object'
                ? $this->asUploadResults($externalUploadResponse, array_is_list($externalUploadResponse))
                : $externalUploadResponse;
        }

        $responseArr = $this->processUpload($file);

        return match ($this->config['defaultReturn'] ?? 'array') {
            'array' => $responseArr,
            'object' => $this->asUploadResults($responseArr, is_array($file)),
            default => $this->returnAsCollection($responseArr, is_array($file)),
        };
    }

    /**
     * Each file's result as an UploadResult, for 'defaultReturn' => 'object'.
     *
     * @return UploadResult|list<UploadResult>
     */
    private function asUploadResults(array $responseArr, bool $several): UploadResult|array
    {
        return $several
            ? array_values(array_map(fn (array $one) => new UploadResult($one), $responseArr))
            : new UploadResult($responseArr);
    }

    /**
     * @return array|UploadResult With 'defaultReturn' => 'object', an UploadResult,
     *         or a list of them for several files.
     */
    public function move(string|array $fileName, string $source_disk): array|UploadResult
    {
        $this->isDiskSet();
        $names = is_array($fileName) ? $fileName : [$fileName];
        $maxFiles = (int) ($this->config['maxFilesPerUpload'] ?? 20);
        if ($maxFiles > 0 && count($names) > $maxFiles) {
            throw new DocumanException('The upload contains more files than allowed.');
        }

        $files = [];
        $totalBytesCopied = 0;

        try {
            foreach ($names as $name) {
                if (!is_string($name)) {
                    throw new DocumanException('File names must be strings.');
                }
                $this->assertSafeStorageFileName($name);

                [$files[], $bytesCopied] = $this->copyFromSourceDisk($source_disk, $name, $totalBytesCopied);
                $totalBytesCopied += $bytesCopied;
            }

            $result = $this->processUpload(is_array($fileName) ? $files : ($files[0] ?? null));

            return ($this->config['defaultReturn'] ?? 'array') === 'object'
                ? $this->asUploadResults($result, is_array($fileName))
                : $result;
        } finally {
            foreach ($files as $file) {
                @unlink($file->getPathname());
            }
        }
    }

    /**
     * Bring one file from another disk to a local temporary file, stopping
     * as soon as it passes the size limits.
     *
     * @return array{0: UploadedFile, 1: int} [file, bytes copied]
     */
    private function copyFromSourceDisk(string $sourceDisk, string $name, int $bytesSoFar): array
    {
        $stream = $this->openSourceStream($sourceDisk, $name);
        $maxUploadSize = (int) ($this->config['maxUploadSizeBytes'] ?? 20971520);
        $maxTotalSize = (int) ($this->config['maxTotalUploadSizeBytes'] ?? 41943040);

        //One byte past the limit is enough to know the file is too big,
        //without copying the rest of it.
        $limits = array_filter([
            $maxUploadSize > 0 ? $maxUploadSize : null,
            $maxTotalSize > 0 ? max(0, $maxTotalSize - $bytesSoFar) : null,
        ], fn ($limit) => $limit !== null);
        $copyLength = $limits === [] ? null : min($limits) + 1;

        [$temporaryPath, $bytesCopied] = $this->copyStreamToTempFile($stream, 'documan_move_', $copyLength);

        try {
            if ($bytesCopied === 0) {
                throw new DocumanException("Unable to copy '{$name}' from the source disk.");
            }
            if ($maxUploadSize > 0 && $bytesCopied > $maxUploadSize) {
                throw new DocumanException('The file exceeds the configured maximum upload size.');
            }
            if ($maxTotalSize > 0 && $bytesCopied > $maxTotalSize - $bytesSoFar) {
                throw new DocumanException('The upload exceeds the configured maximum total size.');
            }
        } catch (\Throwable $e) {
            @unlink($temporaryPath);

            throw $e;
        }

        $mimeType = mime_content_type($temporaryPath) ?: 'application/octet-stream';

        return [new UploadedFile($temporaryPath, $name, $mimeType, UPLOAD_ERR_OK, true), $bytesCopied];
    }

    /**
     * Open a stored file for reading, also under the 'original_' prefix
     * that older versions stored originals with.
     *
     * @return resource
     */
    private function openSourceStream(string $sourceDisk, string $name)
    {
        foreach ([$name, 'original_'.$name] as $candidate) {
            try {
                $stream = Storage::disk($sourceDisk)->readStream($candidate);
            } catch (\Throwable) {
                $stream = null;
            }

            if (is_resource($stream)) {
                return $stream;
            }
        }

        throw new DocumanException("Unable to read '{$name}' from the source disk.");
    }

    /**
     * Copy a stream into a new local temporary file and close it.
     *
     * @param resource $stream
     * @return array{0: string, 1: int} [path, bytes copied]
     */
    private function copyStreamToTempFile($stream, string $prefix, ?int $maxBytes = null): array
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);
        $handle = $path === false ? false : fopen($path, 'wb');

        if ($path === false || $handle === false) {
            fclose($stream);
            if ($path !== false) {
                @unlink($path);
            }

            throw new RuntimeException('Unable to create a local temporary file.');
        }

        try {
            $bytesCopied = stream_copy_to_stream($stream, $handle, $maxBytes);
        } finally {
            fclose($handle);
            fclose($stream);
        }

        if ($bytesCopied === false) {
            @unlink($path);

            throw new RuntimeException('Unable to copy the file to a local temporary file.');
        }

        return [$path, $bytesCopied];
    }

    protected function processUpload($file): array
    {
        $this->isDiskSet();

        // Original is now mandatory — always prepend it to whichever sizes the
        // caller selected. Using array union preserves an explicit 'original'
        // entry the caller may have added while guaranteeing it always exists.
        $this->chosenSizes = ['original' => ['width' => 999999, 'height' => 999999]] + $this->chosenSizes;

        $maxFiles = (int) ($this->config['maxFilesPerUpload'] ?? 20);
        if (is_array($file) && $maxFiles > 0 && count($file) > $maxFiles) {
            throw new DocumanException('The upload contains more files than allowed.');
        }
        $this->assertVariantLimit(is_array($file) ? $file : [$file]);
        foreach ($this->chosenSizes as $sizeName => $size) {
            if ($sizeName !== 'original') {
                $this->chosenSizes[$sizeName] = $this->validateSizeDefinition((string) $sizeName, $size);
            }
        }

        $this->writtenFiles = [];
        //Checked before anything is stored.
        $this->storeFormat();

        try {
            return is_array($file)
                ? $this->processUploadMultiple($file)
                : $this->processUploadSingle($file);
        } catch (\Throwable $e) {
            //Nothing refers to these files once the call has failed, so
            //leaving them would fill the disk with orphans.
            $this->removeWrittenFiles();

            throw $e;
        }
    }

    /**
     * The format as() asked to store images in, or null to keep each
     * image's own. Documents are always stored as they are.
     */
    private function storeFormat(): ?string
    {
        if ($this->asFormats === []) {
            return null;
        }

        if (count($this->asFormats) > 1) {
            throw new DocumanException('To upload, as() takes one format, such as as(\'webp\').');
        }

        $format = $this->asFormats[0];
        if (!in_array($format, ['jpg', 'png', 'webp', 'avif'], true)) {
            throw new DocumanException("documan can store images as jpg, png, webp or avif, not '{$format}'.");
        }

        return $format;
    }

    /**
     * Every image in the call produces one file per chosen size.
     */
    private function assertVariantLimit(array $files): void
    {
        $maxVariants = (int) ($this->config['maxVariantsPerUpload'] ?? 20);
        $imageCount = 0;

        foreach ($files as $candidate) {
            $mimeType = $candidate instanceof UploadedFile ? $candidate->getMimeType() : null;
            if (is_string($mimeType) && documan_mime_group($mimeType) === 'image') {
                $imageCount++;
            }
        }

        if ($maxVariants > 0 && count($this->chosenSizes) * $imageCount > $maxVariants) {
            throw new DocumanException('The upload requests more image variants than allowed.');
        }
    }

    /**
     * Take back everything a failed upload call stored.
     */
    private function removeWrittenFiles(): void
    {
        foreach ($this->writtenFiles as $name) {
            try {
                Storage::disk($this->getDisk())->delete($name);
            } catch (\Throwable $e) {
                logger()->warning('Documan: could not remove a file from a failed upload: '.$name, ['exception' => $e]);
            }
        }

        $this->writtenFiles = [];
    }

    /**
     * A variant and, when WebP or AVIF copies are on, its .webp and .avif twins.
     */
    private function rememberVariant(string $fileName): void
    {
        $this->writtenFiles[] = $fileName;

        foreach (ImageResizer::copiesSwitchedOn($fileName, $this->config) as $copy) {
            $this->writtenFiles[] = $copy;
        }
    }

    protected function processUploadSingle($file): array
    {
        if (!$file instanceof UploadedFile) {
            throw new DocumanException('Only uploaded files can be processed.');
        }

        $maxUploadSize = (int) ($this->config['maxUploadSizeBytes'] ?? 20971520);
        $fileSize = $file->getSize();
        if ($maxUploadSize > 0 && ($fileSize === false || $fileSize > $maxUploadSize)) {
            throw new DocumanException('The file exceeds the configured maximum upload size.');
        }

        [$extnGroup, $extension] = $this->resolveTypeAndExtension($file);

        $fileName = Str::random();
        $this->prepareStoragePath();
        $this->filename = $fileName.'.'.$extension;
        $this->setResultRoots();

        $this->formFile = $file;
        if ($extnGroup === 'image') {
            return $this->_processImage($extnGroup, $fileName, $extension);
        }

        return $this->_processOtherDocs($extnGroup);
    }

    /**
     * Decide what the file is from its contents, and the extension to
     * store it under.
     *
     * @return array{0: string, 1: string} [group, extension]
     */
    private function resolveTypeAndExtension(UploadedFile $file): array
    {
        $mimeType = $file->getMimeType();
        if (!is_string($mimeType) || $mimeType === '') {
            throw new DocumanException('Unable to determine the uploaded file type.');
        }

        $clientExtension = strtolower($file->getClientOriginalExtension());
        $group = documan_mime_group($mimeType);

        if ($group && array_key_exists($group, $this->allowedFileExtensions)) {
            //The extension follows the contents, never the name the client
            //sent: a PNG uploaded as photo.jpg is stored as .png.
            $candidates = documan_extensions_for_mime($mimeType);
            if (in_array($clientExtension, $candidates, true)) {
                array_unshift($candidates, $clientExtension);
            }

            foreach ($candidates as $candidate) {
                if (in_array($candidate, $this->allowedFileExtensions[$group], true)) {
                    return [$group, $candidate];
                }
            }
        }

        //Types added with addExtension() are not ones this package can
        //recognise by content, so they are matched on the file's extension.
        $others = $this->allowedFileExtensions['others'] ?? [];
        if (in_array($clientExtension, $others, true)) {
            $this->assertNotExecutableExtension($clientExtension);

            return ['others', $clientExtension];
        }

        throw new DocumanException("File type '{$mimeType}' is not allowed.");
    }

    /**
     * Extensions a web server may run are refused even when added by hand.
     */
    private function assertNotExecutableExtension(string $extension): void
    {
        $executable = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'phps', 'pht', 'cgi', 'pl', 'sh', 'htaccess'];

        if (in_array($extension, $executable, true)) {
            throw new DocumanException("Files with the '{$extension}' extension cannot be uploaded.");
        }
    }

    /**
     * Where the links and paths in the upload result are rooted.
     */
    private function setResultRoots(): void
    {
        $this->linkPath = '';
        $this->localPath = '';
        $fileSysDisk = $this->getFileSystemDisk($this->getDisk());

        if ($this->returnResultWithLinks) {
            $this->linkPath = isset($fileSysDisk['url']) ? rtrim((string) $fileSysDisk['url'], '/') : '';
        }

        if ($this->returnResultWithPaths) {
            $this->localPath = (string) ($fileSysDisk['root'] ?? '');
        }
    }

    /**
     * The link reported for a stored file: the disk's configured url when
     * it has one, otherwise whatever its driver gives. A private file on
     * a remote disk gets the signed URL show() would give, since its
     * plain one is refused.
     */
    private function linkFor(string $fileName): ?string
    {
        $disk = (string) $this->getDisk();

        if ($this->getVisibility() === 'private' && !$this->isLocalDisk($disk)) {
            try {
                return $this->remoteUrl($disk, $fileName);
            } catch (\Throwable) {
                return null;
            }
        }

        if ($this->linkPath !== '') {
            return $this->linkPath.'/'.$fileName;
        }

        try {
            return $this->urlDisk($this->getDisk())->url($fileName);
        } catch (\Throwable) {
            return null;
        }
    }

    private function _processOtherDocs($extnGroup): array
    {
        $path = (string) $this->formFile->getRealPath();
        $background = $extnGroup === 'pdf' && !$this->aiSkipped && $this->aiRunsInBackground($this->aiTasks);

        //Asked first, so a document that fails a check is never stored.
        $ai = $background ? null : $this->aiResultForDocument($path, (string) $extnGroup);
        $extension = pathinfo($this->filename, PATHINFO_EXTENSION);
        $this->filename = $this->nameFromAi($ai, pathinfo($this->filename, PATHINFO_FILENAME)).'.'.$extension;
        $fileNameInSizes = ['fileType' => $extnGroup, 'base_name' => $this->filename];
        $this->putFileFromPath($path, $this->filename);

        if ($this->returnResultWithLinks) {
            $fileNameInSizes['link'] = $this->linkFor($this->filename);
        }

        if ($this->returnResultWithPaths) {
            $fileNameInSizes['path'] = ($this->localPath)
                ? $this->localPath.'/'.$this->filename
                : null;
        }

        if ($background) {
            $ai = $this->queueAi($this->filename, $this->aiTasks);
        }

        return $ai === null ? $fileNameInSizes : $fileNameInSizes + ['ai' => new AiResult($ai)];
    }

    private function assertUploadLimits(mixed $files): void
    {
        $files = is_array($files) ? $files : [$files];
        $maxFiles = (int) ($this->config['maxFilesPerUpload'] ?? 20);
        if ($maxFiles > 0 && count($files) > $maxFiles) {
            throw new DocumanException('The upload contains more files than allowed.');
        }

        $maxUploadSize = (int) ($this->config['maxUploadSizeBytes'] ?? 20971520);
        $maxTotalSize = (int) ($this->config['maxTotalUploadSizeBytes'] ?? 41943040);
        $totalSize = 0;
        foreach ($files as $file) {
            if (!$file instanceof UploadedFile) {
                throw new DocumanException('Only uploaded files can be processed.');
            }

            $fileSize = $file->getSize();
            if ($maxUploadSize > 0 && ($fileSize === false || $fileSize > $maxUploadSize)) {
                throw new DocumanException('The file exceeds the configured maximum upload size.');
            }
            if ($fileSize === false || ($maxTotalSize > 0 && $fileSize > $maxTotalSize - $totalSize)) {
                throw new DocumanException('The upload exceeds the configured maximum total size.');
            }
            if ($maxTotalSize > 0) {
                $totalSize += $fileSize;
            }
        }
    }

    private function _processImage(string $extnGroup, string $fileName, string $extension): array
    {
        [$localSourcePath, $isTempSourcePath] = $this->resolveLocalImageSourcePath();
        [$cleanPath, $isCleanTemp] = [$localSourcePath, false];

        try {
            //as() picks the format to store in. Browsers can't show HEIC,
            //so an iPhone photo is stored as JPEG unless as() says otherwise.
            $target = $this->storeFormat() ?? (in_array($extension, ['heic', 'heif'], true) ? 'jpg' : null);
            if ($target !== null && $target !== FileTypes::format($extension)) {
                $converted = (new ImageResizer((string) $this->getDisk()))->convert($localSourcePath, $target);
                if ($isTempSourcePath) {
                    @unlink($localSourcePath);
                }
                [$localSourcePath, $isTempSourcePath, $extension] = [$converted, true, $target];
                [$cleanPath, $isCleanTemp] = [$localSourcePath, false];
            }

            $this->assertImageWithinLimits($localSourcePath);

            //Cleaned once, so the original and every size come from a
            //copy without the hidden data, such as the GPS position.
            [$cleanPath, $isCleanTemp] = (new MetadataStripper)->strip($localSourcePath, $this->metadataMode());

            return $this->storeImage($cleanPath, $extnGroup, $fileName, $extension);
        } finally {
            if ($isCleanTemp) {
                @unlink($cleanPath);
            }
            // Only clean up temp files that we materialized from a remote
            // disk. Locally-uploaded files are left untouched — their
            // lifecycle is not owned by us.
            if ($isTempSourcePath) {
                @unlink($localSourcePath);
            }
        }
    }

    /**
     * Check for a duplicate, ask the AI, pick the name, then store the
     * original and every size. Anything that can refuse the image runs
     * before the first file is written.
     */
    private function storeImage(string $cleanPath, string $group, string $fileName, string $extension): array
    {
        $fingerprint = $this->fingerprintFor($cleanPath);
        $tasks = $this->aiTasksToRun();
        $background = $this->aiRunsInBackground($tasks);
        $ai = $background ? null : $this->aiResultFor($cleanPath);

        // The original is the base_name itself — no prefix. It is always
        // stored synchronously so queue jobs have a source to read from.
        $fileName = $this->nameFromAi($ai, $fileName);
        $baseFileName = $fileName.'.'.$extension;
        $this->putFileFromPath($cleanPath, $baseFileName);

        $focus = is_array($ai['focus'] ?? null) ? $ai['focus'] : null;
        $result = $this->storeSizes(['fileType' => $group, 'base_name' => $baseFileName], $cleanPath, $fileName, $extension, $focus);

        if ($background) {
            $ai = $this->queueAi($baseFileName, $tasks, $this->cropSizes($fileName, $extension));
        } elseif ($ai !== null && !isset($ai['error'])) {
            $ai = $this->followUpAi($ai, $cleanPath, $baseFileName);
        }

        return $result + array_filter(['fingerprint' => $fingerprint, 'ai' => $ai === null ? null : new AiResult($ai)], fn ($value) => $value !== null);
    }

    /**
     * Store the blacked-out copy for redact(), and give its link.
     *
     * @param array<string, mixed> $ai
     * @return array<string, mixed>
     */
    private function followUpAi(array $ai, string $path, string $baseFileName): array
    {
        if (!isset($ai['redact'])) {
            return $ai;
        }

        $this->writtenFiles[] = AiFollowUp::REDACTED_PREFIX.$baseFileName;
        $ai = (new AiFollowUp((string) $this->getDisk(), $this->getVisibility()))->apply($ai, $path, $baseFileName);
        if ($this->returnResultWithLinks && is_string($ai['redact']['file'] ?? null)) {
            $ai['redact']['link'] = $this->linkFor($ai['redact']['file']);
        }

        return $ai;
    }

    /**
     * Make each chosen size from the cleaned image and record it in the result.
     *
     * @param array{x: float, y: float}|null $focus Where a cropping size is centred.
     */
    private function storeSizes(array $result, string $sourcePath, string $fileName, string $extension, ?array $focus = null): array
    {
        $baseFileName = $fileName.'.'.$extension;

        foreach ($this->chosenSizes as $key => $size) {
            $this->filename = $key === 'original'
                ? $baseFileName
                : $key.'_'.$fileName.'.'.$extension;

            if ($key !== 'original') {
                $this->createVariant($sourcePath, $baseFileName, $this->filename, $size, $focus);
                $result = $this->addCopies($result, (string) $key, $this->filename);
            }

            $result = $this->addToResult($result, (string) $key, $this->filename);
        }

        return $result;
    }

    /**
     * Remove the hidden data from images, such as the GPS position. The
     * mode set on the call wins over the config. A config from before this
     * setting existed removes only the GPS position.
     */
    public function stripMetadata(string|bool $mode = MetadataStripper::ALL): static
    {
        $this->stripMetadataMode = MetadataStripper::mode($mode) ?? false;

        return $this;
    }

    /**
     * Store this upload's images with all their hidden data.
     */
    public function keepMetadata(): static
    {
        $this->stripMetadataMode = false;

        return $this;
    }

    private function metadataMode(): ?string
    {
        if ($this->stripMetadataMode !== null) {
            return $this->stripMetadataMode ?: null;
        }

        return MetadataStripper::mode(array_key_exists('strip_metadata', $this->config)
            ? $this->config['strip_metadata']
            : MetadataStripper::LOCATION);
    }

    /**
     * Record a size's WebP and AVIF copies: their names under 'copies', and
     * their links under 'copy_links' when links are returned. A copy this
     * server's image engine can't write is left out, since none is made.
     */
    private function addCopies(array $result, string $size, string $fileName): array
    {
        foreach (ImageResizer::copiesSwitchedOn($fileName, $this->config) as $format => $copy) {
            if (!ImageResizer::engineWrites($format)) {
                continue;
            }

            $result['copies'][$size][$format] = $copy;
            if ($this->returnResultWithLinks) {
                $result['copy_links'][$size][$format] = $this->linkFor($copy);
            }
        }

        return $result;
    }

    /**
     * Record one stored size in the upload result.
     */
    private function addToResult(array $result, string $size, string $fileName): array
    {
        $result['variations'][$size] = $fileName;

        if ($this->returnResultWithLinks) {
            $result['links'][$size] = $this->linkFor($fileName);
        }

        if ($this->returnResultWithPaths) {
            $result['paths'][$size] = $this->localPath ? $this->localPath . '/' . $fileName : null;
        }

        return $result;
    }

    /**
     * Refuse a file that is not an image, or one too large to decode safely.
     */
    private function assertImageWithinLimits(string $path): void
    {
        $dimensions = @getimagesize($path);
        if ($dimensions === false || $dimensions[0] <= 0 || $dimensions[1] <= 0) {
            throw new DocumanException('Invalid image file or dimensions.');
        }

        $maxPixels = (int) ($this->config['maxImagePixels'] ?? 40000000);
        if ($maxPixels > 0 && $dimensions[0] > intdiv($maxPixels, $dimensions[1])) {
            throw new DocumanException('Source image exceeds the configured maximum pixel count.');
        }
    }

    /**
     * Make one size now, or hand it to the queue when that is switched on.
     * A cropping size is cut around $focus, or the centre without one.
     *
     * @param array{width: int, height: int, crop?: bool} $size
     * @param array{x: float, y: float}|null $focus
     */
    private function createVariant(string $localSourcePath, string $baseFileName, string $target, array $size, ?array $focus = null): void
    {
        $crop = ($size['crop'] ?? false) === true;
        [$focusX, $focusY] = [(float) ($focus['x'] ?? 0.5), (float) ($focus['y'] ?? 0.5)];

        if (!($this->config['queue']['enabled'] ?? false)) {
            $this->rememberVariant($target);
            $resizer = (new ImageResizer($this->getDisk()))->setVisibility($this->getVisibility());
            if ($crop) {
                $resizer->cropAround($focusX, $focusY);
            }
            $resizer->resizeAndPreserveExif($localSourcePath, $target, $size['width'], $size['height']);

            return;
        }

        $job = new \Tekkenking\Documan\Jobs\ProcessDocumanImage(
            disk: $this->getDisk(),
            sourceFileName: $baseFileName,   // plain base_name, no prefix
            targetFileName: $target,
            width: $size['width'],
            height: $size['height'],
            visibility: $this->getVisibility(),
            crop: $crop ? [$focusX, $focusY] : null,
        );

        if ($this->config['queue']['connection'] ?? null) {
            $job->onConnection($this->config['queue']['connection']);
        }

        if ($this->config['queue']['name'] ?? null) {
            $job->onQueue($this->config['queue']['name']);
        }

        dispatch($job);
    }

    /**
     * Resolve a local filesystem path that can be handed to the image
     * resizer. Supports:
     *
     *  - an UploadedFile (its PHP tmp upload path is always local)
     *  - an already-local absolute path (string, existing file)
     *  - an object key on a remote/S3-compatible disk (e.g. DigitalOcean
     *    Spaces) — the object is streamed to a secure local temp file so it
     *    can be processed by the resizer.
     *
     * @return array{0: string, 1: bool} [$localPath, $isTemporaryFile]
     */
    private function resolveLocalImageSourcePath(): array
    {
        if ($this->formFile instanceof UploadedFile) {
            $path = $this->formFile->getRealPath();

            if ($path !== false && $path !== '') {
                return [$path, false];
            }
        }

        if (is_string($this->formFile) && is_file($this->formFile)) {
            return [$this->formFile, false];
        }

        $fetched = is_string($this->formFile) ? $this->fetchStoredImage($this->formFile) : null;
        if ($fetched !== null) {
            return [$fetched, true];
        }

        $sourceType = is_object($this->formFile) ? get_class($this->formFile) : gettype($this->formFile);

        throw new RuntimeException(
            'Unable to resolve a local image source path for resizing '
            . "(disk: " . ($this->getDisk() ?? 'none') . ", source type: {$sourceType})."
        );
    }

    /**
     * Copy an image already on the configured (possibly remote) disk to a
     * local temporary file, or null when there is no such file.
     */
    private function fetchStoredImage(string $name): ?string
    {
        if ($name === '' || !$this->getDisk()) {
            return null;
        }

        try {
            $stream = Storage::disk($this->getDisk())->readStream($name);
        } catch (\Throwable $e) {
            return null;
        }

        if (!is_resource($stream)) {
            return null;
        }

        [$tmpPath, $bytesCopied] = $this->copyStreamToTempFile($stream, 'documan_');

        if ($bytesCopied === 0) {
            @unlink($tmpPath);

            throw new RuntimeException('The stored image is empty (disk: '.$this->getDisk().').');
        }

        return $tmpPath;
    }

    protected function processUploadMultiple(array $files): array
    {
        $fileNames = [];
        foreach ($files as $file) {
            $fileNames[] = $this->processUploadSingle($file);
        }

        return $fileNames;
    }

    private function putFileFromPath(string|false $path, string $targetFileName): void
    {
        if ($path === false) {
            throw new RuntimeException('Unable to determine the source file path.');
        }

        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Unable to open the source file.');
        }

        $this->writtenFiles[] = $targetFileName;

        try {
            Storage::disk($this->getDisk())->put(
                $targetFileName,
                $stream,
                ['visibility' => $this->getVisibility()]
            );
        } finally {
            fclose($stream);
        }
    }
}
