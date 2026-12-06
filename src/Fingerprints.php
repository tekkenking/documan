<?php

declare(strict_types=1);

namespace Tekkenking\Documan;

use Tekkenking\Documan\Ai\UploadRejected;

/**
 * Spotting the same image uploaded twice, with no AI. Each image upload
 * gets a 'fingerprint' in its result; keep it with your record and pass
 * the ones you have to ->rejectDuplicateOf().
 */
trait Fingerprints
{
    /** @var array<int, string>|null */
    private ?array $duplicateOf = null;

    /**
     * Whether two fingerprints are the same picture, give or take resizing
     * and re-saving.
     */
    public static function isDuplicate(string $a, string $b, ?int $tolerance = null): bool
    {
        return Fingerprint::similar($a, $b, $tolerance ?? (int) config('documan.fingerprints.tolerance', Fingerprint::TOLERANCE));
    }

    /**
     * Refuse an image that matches any of these fingerprints, before it is
     * stored or sent to the AI.
     *
     * @param iterable<int, string|null> $fingerprints
     */
    public function rejectDuplicateOf(iterable $fingerprints): static
    {
        $this->duplicateOf = [];
        foreach ($fingerprints as $fingerprint) {
            if (Fingerprint::valid($fingerprint)) {
                $this->duplicateOf[] = $fingerprint;
            }
        }

        return $this;
    }

    /**
     * The image's fingerprint, or null when fingerprints are off and none
     * is needed. Throws when it matches one passed to rejectDuplicateOf().
     */
    private function fingerprintFor(string $imagePath): ?string
    {
        $enabled = (bool) ($this->config['fingerprints']['enabled'] ?? false);
        if (!$enabled && $this->duplicateOf === null) {
            return null;
        }

        $fingerprint = Fingerprint::of($imagePath);
        foreach ($this->duplicateOf ?? [] as $existing) {
            if (self::isDuplicate($fingerprint, $existing)) {
                throw new UploadRejected('This image has already been uploaded.', 'duplicate');
            }
        }

        return $fingerprint;
    }
}
