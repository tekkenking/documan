<?php

declare(strict_types=1);

namespace Tekkenking\Documan;

use Tekkenking\Documan\Ai\Results\AiResult;

class DocumanSingle extends DocumanBase
{
    /** What the AI answered about the file, or null when nothing was asked. */
    public ?AiResult $ai = null;

    public function set(array $documanArr): static
    {
        $this->ai = ($documanArr['ai'] ?? null) instanceof AiResult ? $documanArr['ai'] : null;

        return parent::set($documanArr);
    }
}
