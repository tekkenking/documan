<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Results;

/** What redact() covered, and where the blacked-out copy is. */
final class Redaction extends AiData
{
    /** @var list<RedactedArea> */
    public readonly array $areas;

    /** The copy's name on the disk, such as 'redacted_AbCdEfGhIj.jpg', from an upload. */
    public readonly ?string $file;

    /** The copy's local path, from Documan::analyze(). Move it or delete it. */
    public readonly ?string $path;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->areas = array_values(array_map(fn ($area) => new RedactedArea((array) $area), (array) ($data['areas'] ?? [])));
        $this->file = is_string($data['file'] ?? null) ? $data['file'] : null;
        $this->path = is_string($data['path'] ?? null) ? $data['path'] : null;
    }
}
