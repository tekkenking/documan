<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Tekkenking\Documan\DocumanException;

/**
 * An image failed a check asked for on the upload, such as verifyIf(). The
 * message is worded for the person who uploaded it; nothing was stored.
 * Rendered as a 422 response, like other documan errors.
 */
final class ImageRejected extends DocumanException
{
    /**
     * @param string $check The check that failed: 'verify', 'moderate' or 'readable', or '' when none could run.
     * @param array<string, mixed> $result Everything the model answered, as the upload's ['ai'] would hold it.
     */
    public function __construct(string $message, public readonly string $check = '', public readonly array $result = [])
    {
        parent::__construct($message);
    }

    /**
     * The checks could not run, so the image is not accepted unchecked.
     */
    public static function unchecked(): self
    {
        return new self('This image could not be checked right now. Please try again.');
    }

    /**
     * A file that is not an image can't pass an image check.
     */
    public static function notAnImage(): self
    {
        return new self('Only images can be accepted here.');
    }
}
