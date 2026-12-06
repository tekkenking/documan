<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

/**
 * A task that can fail, such as verifyIf(), moderate() or readable(). A
 * failed check rejects the upload unless on_failed_check is 'report'.
 */
interface AiCheck extends AiTask
{
    /**
     * Why the image fails, worded for the person who uploaded it, or null
     * when it passes.
     *
     * @param array<string, mixed> $result The task's tidied result.
     */
    public function failure(array $result): ?string;
}
