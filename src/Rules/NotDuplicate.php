<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\Fingerprint;

/**
 * Fails an image that matches any of the fingerprints given, with no AI.
 * Anything that isn't an image passes: check the type with another rule.
 */
final class NotDuplicate implements ValidationRule
{
    /** @var list<string> */
    private array $known = [];

    /**
     * @param iterable<int, string|null> $fingerprints
     */
    public function __construct(iterable $fingerprints)
    {
        foreach ($fingerprints as $fingerprint) {
            if (Fingerprint::valid($fingerprint)) {
                $this->known[] = $fingerprint;
            }
        }
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $fingerprint = $this->known === [] ? null : Documan::fingerprint($value);
        if ($fingerprint === null) {
            return;
        }

        foreach ($this->known as $known) {
            if (Documan::isDuplicate($fingerprint, $known)) {
                $fail('This image has already been uploaded.');

                return;
            }
        }
    }
}
