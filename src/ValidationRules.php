<?php

declare(strict_types=1);

namespace Tekkenking\Documan;

use Tekkenking\Documan\Rules\DocumanFile;
use Tekkenking\Documan\Rules\FileCheck;
use Tekkenking\Documan\Rules\NotDuplicate;

/**
 * Every validation rule documan has, from one place:
 *
 *     'photo' => ['required', Documan::fileType('image'), Documan::notDuplicateOf($known)],
 *     'licence' => ['required', Documan::rule()->verifyIf('a driver licence')],
 */
trait ValidationRules
{
    /**
     * Allow only these kinds of file, judged by the content, not the name:
     * 'image', 'pdf', 'document', 'excel' or 'powerpoint'. None means all of them.
     */
    public static function fileType(string ...$groups): DocumanFile
    {
        return new DocumanFile($groups);
    }

    /**
     * Fail an image that matches any of these fingerprints. No AI.
     *
     * @param iterable<int, string|null> $fingerprints
     */
    public static function notDuplicateOf(iterable $fingerprints): NotDuplicate
    {
        return new NotDuplicate($fingerprints);
    }

    /**
     * AI checks on an image or PDF, as a rule:
     * Documan::rule()->verifyIf('a driver licence')->notExpired().
     */
    public static function rule(): FileCheck
    {
        return new FileCheck();
    }
}
