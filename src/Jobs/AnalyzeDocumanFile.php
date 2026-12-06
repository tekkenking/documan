<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;
use Tekkenking\Documan\Ai\AiFollowUp;
use Tekkenking\Documan\Ai\ImageAnalyzer;
use Tekkenking\Documan\Ai\Tasks\AiCheck;
use Tekkenking\Documan\Ai\Tasks\AiTask;
use Tekkenking\Documan\Events\FileAnalysisFailed;
use Tekkenking\Documan\Ai\Results\AiResult;
use Tekkenking\Documan\Events\FileAnalyzed;
use Tekkenking\Documan\Events\FileFailedCheck;

/**
 * Asks the AI about a stored file after the upload has returned, for
 * ->inBackground(). Fires FileAnalyzed, then FileFailedCheck for a failed
 * check, or FileAnalysisFailed when every try fails.
 */
class AnalyzeDocumanFile implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var array<int, int> Seconds to wait before each retry. */
    public array $backoff = [10, 60];

    /**
     * @param array<string, AiTask> $tasks
     * @param array<string, array{width: int, height: int, crop?: bool}> $cropSizes Cropped sizes to cut again around the AI's focus point.
     * @param array<string, mixed> $context Passed through to the events.
     */
    public function __construct(
        public readonly string $disk,
        public readonly string $baseName,
        public readonly array $tasks,
        public readonly ?string $aiConnection = null,
        public readonly ?string $aiModel = null,
        public readonly array $cropSizes = [],
        public readonly string $visibility = 'public',
        public readonly array $context = [],
    ) {
    }

    public function handle(): void
    {
        $path = $this->download();

        try {
            $result = (new ImageAnalyzer((array) config('documan.ai', []), (array) config('documan.defaultImageSizes', [])))
                ->run($path, $this->tasks, $this->aiConnection, $this->aiModel);
            $result = (new AiFollowUp($this->disk, $this->visibility))
                ->apply($result, $path, $this->baseName, $this->cropSizes);
        } finally {
            @unlink($path);
        }

        $answer = new AiResult($result);
        FileAnalyzed::dispatch($this->disk, $this->baseName, $answer, $this->context);
        foreach ($this->tasks as $name => $task) {
            $message = $task instanceof AiCheck ? $task->failure((array) ($result[$name] ?? [])) : null;
            if ($message !== null) {
                FileFailedCheck::dispatch($this->disk, $this->baseName, $name, $message, $answer, $this->context);
            }
        }
    }

    public function failed(\Throwable $e): void
    {
        logger()->warning('documan: the background AI analysis failed for '.$this->baseName.': '.$e->getMessage());
        FileAnalysisFailed::dispatch($this->disk, $this->baseName, $e->getMessage(), $this->context);
    }

    private function download(): string
    {
        $stream = Storage::disk($this->disk)->readStream($this->baseName);
        $path = tempnam(sys_get_temp_dir(), 'documan_ai_');
        if (!is_resource($stream) || $path === false) {
            throw new \RuntimeException("documan: {$this->baseName} could not be read for the AI.");
        }

        try {
            file_put_contents($path, $stream);
        } finally {
            fclose($stream);
        }

        return $path;
    }
}
