<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Tekkenking\Documan\Ai\Results\AiResult;
use Tekkenking\Documan\DocumanException;

/**
 * A file failed a check asked for on the upload, such as verifyIf(). The
 * message is worded for the person who uploaded it; nothing was stored.
 * Rendered as a 422 response, like other documan errors.
 */
final class UploadRejected extends DocumanException
{
    /**
     * @param string $check The check that failed, such as 'verify' or 'find', or '' when none could run.
    /** Everything the model answered, as the upload's ['ai'] would have held it. */
    public readonly AiResult $result;

    /**
     * @param array<string, mixed> $result
     */
    public function __construct(string $message, public readonly string $check = '', array $result = [])
    {
        parent::__construct($message);
        $this->result = new AiResult($result);
    }

    /**
     * The checks could not run, so the file is not accepted unchecked.
     */
    public static function unchecked(): self
    {
        return new self('This file could not be checked right now. Please try again.');
    }

    /**
     * A file that is neither an image nor a PDF can't pass a check.
     */
    public static function notCheckable(): self
    {
        return new self('Only images and PDFs can be checked here.');
    }
}
