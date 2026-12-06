<?php

declare(strict_types=1);

namespace Tekkenking\Documan;


use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tekkenking\Documan\Ai\UsesAi;

/**
 * version 0.4.1
 *
 * //How to upload
 * This return array [
 *  'base_name' => 'mainFileName'
 *  'variations'  =>  [
 *      'original' => 'original_mainFileName'
 *      ]
 *  ]
 *
 * @required
 *  - You must set disk either passing it directly to te documan(diskName) or through setDisk(diskName) method, which is a key under disks array key from filesystem config file
 *
 * @optional
 *  - setSizes(array $sizes): You can add sizes to the default sizes
 *
 * @default size methods
 * ->small()
 * ->thumbnail()
 * ->medium()
 * ->custom(280, 400) // require 2 params(width, height)
 *
 * @handles the upload
 *  ->upload($request, 'fileName') //$request object from post | 'fileName' the name given at input tag from the html form
 *
documan()
->setDisk('agent_photo')
->setSizes([
'large' =>  ['width' => 1000, 'height' => 1000]
])
->small()
->thumbnail()
->medium()
->custom(280, 400)
->upload($request, 'agent_photo');

//How to display the image
 *  To view the uploaded image is different variants
 * @required
 *  - You must set disk either passing it directly to te documan(diskName) or through setDisk(diskName) method, which is a key under disks array key from filesystem config file
 *  ->show($fileBaseName) // This is the file base name
 *
 * @default sizes
 *  * @default size methods
 * ->small()
 * ->thumbnail()
 * ->medium()
 * ->custom($customSizeName) // optional 1 params('large'), else defaults to 'custom'
 *
documan('agent_photo')
->show($fileBaseName, true) //Show method accepts 2 param [1 requred, 2 optional (To return only file name)]
->medium()

 */

class Documan implements \JsonSerializable, \Stringable
{
    use ReadDocuman, WriteDocuman, ImageSizes, UsesAi, Fingerprints, WorksWithOtherPackages, ValidationRules;

    protected array $allowedFileExtensions = [];

    private ?string $disk = null;

    private array $chosenSizes = [];

    private ?string $showFile = null;

    /**
     * @var list<string> Set by as(). Showing: the formats to show instead of each
     * size, in order. Uploading: the one format to store the image in.
     */
    private array $asFormats = [];

    /** The upload reference sent to the external show adapter, set by withAssetId(). */
    private ?string $showAssetId = null;

    private bool $onlyFileName = false;

    private array $arrFilesToShow = [];

    private ?string $remoteHost = null;

    private bool $returnResultWithLinks = false;

    private bool $returnResultWithPaths = false;

    private string $linkPath = '';

    private string $localPath = '';

    public string $filename = '';

    private array $config = [];

    private string $visibility = 'public';


    /**
     * @param string $disk
     */
    public function __construct(string $disk= '')
    {
        $this->setupConfig($disk);
    }

    /**
     * @param string $disk
     * @return void
     */
    private function setupConfig(string $disk): void
    {
        $this->config = config('documan');

        if($this->config) {
            $this->allowedFileExtensions = $this->config['allowedFileExtensions'];
            $this->defaultSizes = $this->config['defaultImageSizes'];

            //return upload with links
            $this->returnWithLinks($this->config['returnUploadWith']['links']);

            //return upload with paths
            $this->returnWithPaths($this->config['returnUploadWith']['paths']);

            //The disk named on the call wins; the configured one is the
            //fallback. This used to be config ?? $disk, and since the
            //shipped config holds '' rather than null, the disk passed to
            //documan('name') was never used.
            $this->setDisk($disk !== '' ? $disk : ($this->config['disk'] ?? ''));

            // Set visibility from config (defaults to 'public' if not present)
            $this->visibility = $this->config['s3_visibility'] ?? 'public';

            //Are there default sizes to be uploaded at all time
            //'uploadDefaulImageSizes' is the original, misspelled key. It
            //is still read so a published config keeps working.
            $alwaysUpload = $this->config['uploadDefaultImageSizes']
                ?? $this->config['uploadDefaulImageSizes']
                ?? [];

            foreach($alwaysUpload as $sizeKey){
                $this->chosenSizes[$sizeKey] = $this->defaultSizes[$sizeKey];
            }

        }

    }



    /**
     * Delete a file and all its size variants from the configured disk.
     *
     * Behaviour is controlled by config('documan.delete.mode'):
     *   'hard' (default) — files are permanently removed.
     *   'soft'           — files are moved to the trash folder (config: delete.trash_folder)
     *                      on the same disk, allowing recovery before a hard purge.
     *
     * Backward compatibility: both the legacy prefixed original (`original_abc.jpg`)
     * and the current un-prefixed original (`abc.jpg`) are handled automatically.
     *
     * @param string|array $baseName The base_name returned by upload()
     * @param array $additionalSizes Runtime-defined size names to delete
     * @return bool
     */
    public function delete(string|array $baseName, array $additionalSizes = []): bool
    {
        $this->isDiskSet();
        $disk = Storage::disk($this->getDisk());

        $mode        = $this->config['delete']['mode'] ?? 'hard';
        $trashFolder = trim($this->config['delete']['trash_folder'] ?? 'trash', '/');
        //'redacted' is the blacked-out copy made by ->redact().
        $sizes       = array_unique(array_merge(array_keys($this->defaultSizes), ['custom', 'redacted'], $additionalSizes));

        foreach (explode('/', $trashFolder) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_contains($segment, '\\')) {
                throw new DocumanException('The configured trash folder is invalid.');
            }
        }

        foreach (is_array($baseName) ? $baseName : [$baseName] as $name) {
            foreach ($this->storedNamesFor($name, $sizes) as $candidate) {
                try {
                    if ($mode === 'soft') {
                        $disk->move($candidate, $trashFolder . '/' . $candidate);
                    } else {
                        $disk->delete($candidate);
                    }
                } catch (\Throwable $e) {
                    logger()->debug('Documan delete skipped missing file: ' . $candidate, ['exception' => $e]);
                }
            }
        }

        return true;
    }

    /**
     * Every name an upload may have been stored under.
     *
     *   $name             — the original (no prefix)
     *   'original_'.$name — the original as older versions stored it
     *   '{size}_'.$name   — each resized variant
     *   the same with .webp and .avif — the copies made when outputWebp or outputAvif is on
     *
     * @return array<int, string>
     */
    private function storedNamesFor(mixed $name, array $sizes): array
    {
        if (!is_string($name)) {
            throw new DocumanException('File names must be strings.');
        }
        $this->assertSafeStorageFileName($name);

        $candidates = [$name, 'original_' . $name];

        foreach ($sizes as $size) {
            if (!is_string($size)) {
                throw new DocumanException('Size names must be strings.');
            }
            $this->assertSafeStorageFileName($size);

            $variant = $size . '_' . $name;
            $candidates[] = $variant;
            //The original never has a .webp or .avif copy, only the variants do.
            array_push($candidates, ...ImageResizer::possibleCopies($variant));
        }

        return array_values(array_unique($candidates));
    }

    /**
     * Accept these extensions instead of the config's allowedFileExtensions,
     * for this upload only: ->extensions('jpg', 'png', 'avif'). The file's
     * content must still match. Types added with addExtension() are kept.
     *
     * @param string|array<int, string> ...$extensions
     */
    public function extensions(string|array ...$extensions): static
    {
        $others = array_key_exists('others', $this->allowedFileExtensions) ? ['others' => $this->allowedFileExtensions['others']] : [];
        $this->allowedFileExtensions = FileTypes::grouped($extensions) + $others;

        return $this;
    }

    public function addExtension(array $extns): Documan
    {
        $this->allowedFileExtensions = array_merge($this->allowedFileExtensions, ['others' => $extns]);
        return $this;
    }

    /**
     * @param $size
     * @return mixed|string|null
     */
    public function __get($size): mixed
    {
        if($size === 'plain' || $size === 'ordinary' || Str::startsWith($this->showFile, 'http')) {
            return $this->showFile;
        }

        if($size !== 'original' && !isset($this->defaultSizes[$size])) {
            return '';
        }

        if(!$this->showFile) {
            return '';
        }

        //Resolved on its own rather than through first(): the list that
        //first() reads keeps growing, so a second size asked of the same
        //object used to come back as the first one.
        return $this->resolveShowValue((string) $size, $this->showFile, $this->onlyFileName);
    }

    /**
     * The URL (or file name) of the size most recently asked for, so a
     * show call can be echoed: {{ $user->avatar->medium() }}.
     */
    public function __toString(): string
    {
        if($this->arrFilesToShow !== []) {
            return (string) end($this->arrFilesToShow);
        }

        return (string) $this->showFile;
    }

    /**
     * A model holding a Documan attribute serialises to the stored file
     * name, which is what the database column holds.
     */
    public function jsonSerialize(): mixed
    {
        return $this->showFile;
    }

    /**
     * @param $method
     * @param $args
     * @return Documan
     */
    private function getDocBySize($method, $args): Documan
    {
        if($this->showFile) {
            //A size name or a width. Dimensions given as an array belong
            //to an upload and mean nothing when showing a file.
            $method = (isset($args[0]) && is_scalar($args[0])) ? $args[0] : $method;
            return $this->buildShow($method, $this->showFile, $this->onlyFileName);
        }

        return $this->buildShow($method, $args[0], isset($args[1]));
    }


    /**
     * @param string|null $disk
     * @param string|null $root_uri
     * @return $this
     */
    public function remoteDisk($disk = null, $root_uri = null): Documan
    {
        $root = $root_uri ?? $this->config['remote']['host_url'];

        if(!$root) {
            throw new DocumanException('Remote host url is required in config file of documan');
        }

        if($disk) {
            $diskAsSegment = $disk;
        } elseif($this->config['remote']['disk']) {
            $diskAsSegment = $this->config['remote']['disk'];
        }else {
            $diskAsSegment = $this->getDisk();
        }

        if($diskAsSegment) {
            $diskAsSegment = '/'.$diskAsSegment;
        }

        $this->remoteHost = $root.$diskAsSegment;
        return $this;
    }


    /**
     * Override the upload visibility at runtime.
     *
     * @param string $visibility  'public' or 'private'
     * @return $this
     */
    public function visibility(string $visibility): static
    {
        $this->visibility = $visibility;
        return $this;
    }

    /**
     * @return string
     */
    public function getVisibility(): string
    {
        return $this->visibility;
    }

    /**
     * @param string|null $disk
     * @return Documan
     */
    public function setDisk(?string $disk = null): Documan
    {
        if($disk) {
            $this->disk = $disk;
        }

        return $this;
    }

    /**
     * @return string
     */
    public function getDisk(): ?string
    {
        return $this->disk;
    }

    /**
     * @return void
     */
    private function isDiskSet(): void
    {
        if(!$this->getDisk()) {
            throw new DocumanException('Please set a filesystem disk (setDisk(DiskName) method to upload image');
        }
    }

    private function getFileSystemDisk($disk)
    {
        return config('filesystems.disks.'.$disk);
    }

    /**
     * Determine whether the given disk is backed by the local filesystem
     * driver. Remote/S3-compatible disks (e.g. DigitalOcean Spaces) do not
     * expose a local 'root' path and must never be treated as if they did.
     *
     * @param string|null $disk
     * @return bool
     */
    protected function isLocalDisk(?string $disk): bool
    {
        if (!$disk) {
            return false;
        }

        $driver = config('filesystems.disks.'.$disk.'.driver');

        return $driver === 'local';
    }

    /**
     * The disk as something that can produce URLs.
     *
     * Storage::disk() promises only the bare filesystem contract, which
     * has no url() or temporaryUrl(). Every disk Laravel builds is an
     * adapter that has both.
     */
    protected function urlDisk(?string $disk): FilesystemAdapter
    {
        $storage = Storage::disk($disk);

        if (!$storage instanceof FilesystemAdapter) {
            throw new DocumanException("The '{$disk}' disk cannot produce URLs.");
        }

        return $storage;
    }

    /**
     * Ensure a storage key is a single safe filename rather than a path.
     */
    protected function assertSafeStorageFileName(string $name): void
    {
        if (
            $name === ''
            || $name === '.'
            || $name === '..'
            || str_contains($name, '/')
            || str_contains($name, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $name)
        ) {
            throw new DocumanException('File names must be plain file names without path segments.');
        }
    }


    /**
     * The URL of a file on a local disk, or its bare name.
     *
     * @param bool $onlyFileName
     * @param array $fileSystemDisk
     * @param string $fileName
     */
    private function localFileUrl($onlyFileName, $fileSystemDisk, $fileName): string
    {
        if($onlyFileName) {
            return $fileName;
        }

        //A local disk need not declare a url; Laravel has its own default.
        if(empty($fileSystemDisk['url'])) {
            return $this->urlDisk($this->getDisk())->url($fileName);
        }

        return rtrim($fileSystemDisk['url'], '/').'/'.$fileName;
    }


    /**
     * @return void
     */
    protected function prepareStoragePath(): void
    {
        // Remote/S3-compatible disks (e.g. DigitalOcean Spaces) have no local
        // 'root' directory to create — nothing to prepare in that case.
        if (!$this->isLocalDisk($this->getDisk())) {
            return;
        }

        $path = $this->getFileSystemDisk($this->getDisk())['root'] ?? null;

        if (!$path) {
            return;
        }

        if(!File::isDirectory($path)){
            File::makeDirectory($path, 0755, true, true);
        }

    }

    /**
     * @return $this
     */
    public function returnWithLinks(bool $bool = true): Documan
    {
        $this->returnResultWithLinks = $bool;
        return $this;
    }

    public function returnWithPaths(bool $bool = true): Documan
    {
        $this->returnResultWithPaths = $bool;
        return $this;
    }

    /**
     * @param array $responseArr
     * @return DocumanCollections
     */
    public function returnAsCollection($responseArr, $hasCollection = false): DocumanCollections|DocumanSingle
    {

        if($hasCollection) {
            return new DocumanCollections($responseArr);
        } else {
            return new DocumanSingle($responseArr);
        }
    }

}
