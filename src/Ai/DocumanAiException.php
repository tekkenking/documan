<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Tekkenking\Documan\DocumanException;

/**
 * An AI connection failed: it couldn't be reached, it declined the image,
 * or its answer didn't follow the requested shape.
 */
class DocumanAiException extends DocumanException
{
    public static function declined(string $connection, ?string $reason = null): self
    {
        return new self("documan: the {$connection} AI connection declined to analyse the image".($reason ? ": {$reason}" : '.'));
    }

    public static function badAnswer(string $connection, string $why): self
    {
        return new self("documan: the {$connection} AI connection gave an answer documan can't read: {$why}");
    }
}
