<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

/** What suggestName() came up with. */
final class SuggestedName extends AiData
{
    /** The words, such as 'golden-retriever-catching-frisbee', or null. */
    public readonly ?string $suggested;

    /** A whole file name, such as 'golden-retriever-catching-frisbee-a8f3k2.jpg', from Documan::analyze() only. */
    public readonly ?string $fileName;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->suggested = is_string($data['suggested'] ?? null) ? $data['suggested'] : null;
        $this->fileName = is_string($data['file_name'] ?? null) ? $data['file_name'] : null;
    }
}
