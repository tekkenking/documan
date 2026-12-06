<?php

declare(strict_types=1);

namespace Tekkenking\Documan;

use Tekkenking\Documan\Ai\Analysis;
use Tekkenking\Documan\Metadata\MetadataStripper;
use Tekkenking\Documan\Rules\NotDuplicate;

/**
 * documan's features for files it doesn't store, such as uploads kept with
 * Spatie Media Library: the AI, hidden photo data, and duplicate checks.
 */
trait WorksWithOtherPackages
{
    /**
     * Ask the AI about an uploaded file, a path, or a Media Library item.
     * Chain the features, then ->run().
     */
    public static function analyze(mixed $file): Analysis
    {
        return new Analysis($file);
    }

    /**
     * Remove the GPS position and other hidden data from an image, in place,
     * before another package stores it. Returns the file's path.
     *
     * @param string $mode 'all' keeps only the orientation; 'location' removes only the GPS position.
     */
    public static function removeHiddenData(mixed $file, string $mode = MetadataStripper::ALL): string
    {
        if (is_object($file) && !$file instanceof \SplFileInfo) {
            throw new DocumanException('Remove hidden data before the file is stored: pass the upload, not the stored item.');
        }

        $local = LocalFile::from($file);
        $bytes = file_get_contents($local->path);
        if ($bytes === false) {
            throw new DocumanException('The image could not be read to remove its hidden data.');
        }

        $resolved = MetadataStripper::mode($mode);
        $cleaned = $resolved === null ? $bytes : MetadataStripper::clean($bytes, $resolved);
        if ($cleaned !== $bytes && file_put_contents($local->path, $cleaned) !== strlen($cleaned)) {
            throw new DocumanException('The cleaned image could not be written.');
        }
        clearstatcache(true, $local->path);

        return $local->path;
    }

    /**
     * The image's fingerprint, to keep and compare with isDuplicate(), or
     * null when the file isn't an image.
     */
    public static function fingerprint(mixed $file): ?string
    {
        try {
            $local = LocalFile::from($file);
        } catch (DocumanException) {
            return null;
        }

        try {
            return $local->isImage() ? Fingerprint::of($local->path) : null;
        } finally {
            $local->release();
        }
    }

    /**
     * A validation rule that fails an image matching any of these fingerprints.
     *
     * @param iterable<int, string|null> $fingerprints
     */
    public static function notDuplicateOf(iterable $fingerprints): NotDuplicate
    {
        return new NotDuplicate($fingerprints);
    }
}
