<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Tekkenking\Documan\Ai\Tasks\AiTask;
use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\Jobs\AnalyzeDocumanFile;

/**
 * Asking the AI after the upload has returned, on the queue, so nobody
 * waits for it. The answer arrives as a FileAnalyzed event.
 */
trait RunsInBackground
{
    private ?bool $aiBackground = null;

    /** @var array<string, mixed> */
    private array $aiContext = [];

    /**
     * Store the file now and ask the AI on the queue. $context, such as
     * ['photo_id' => 5], is passed to the events so you know which record
     * the answer is for.
     *
     * @param array<string, mixed> $context
     */
    public function inBackground(array $context = []): static
    {
        $this->aiBackground = true;
        $this->aiContext = $context;

        return $this;
    }

    /** Wait for the AI on this call, even when ai.background is on. */
    public function inForeground(): static
    {
        $this->aiBackground = false;

        return $this;
    }

    /**
     * Whether these tasks go to the queue. A check that refuses uploads,
     * and suggestName(), need the answer before the file is stored, so with
     * ai.background on they stay in the foreground, and with
     * ->inBackground() they are an error.
     *
     * @param array<string, AiTask> $tasks
     */
    private function aiRunsInBackground(array $tasks): bool
    {
        $wanted = $this->aiBackground ?? (bool) ($this->aiSettings()['background'] ?? false);
        if (!$wanted || $tasks === []) {
            return false;
        }

        if (!$this->rejectsFailedChecks($tasks) && !isset($tasks['name'])) {
            return true;
        }
        if ($this->aiBackground === true) {
            throw new DocumanException("Checks that refuse uploads, and suggestName(), need the AI's answer before the file is stored, "
                ."so they can't run in the background. Chain ->onFailedCheck('report') to run checks in the background.");
        }

        return false;
    }

    /**
     * Put the analysis on the queue.
     *
     * @param array<string, AiTask> $tasks
     * @param array<string, array{width: int, height: int, crop?: bool}> $cropSizes
     * @return array{queued: true}
     */
    private function queueAi(string $baseName, array $tasks, array $cropSizes = []): array
    {
        $job = new AnalyzeDocumanFile(
            (string) $this->getDisk(), $baseName, $tasks, $this->aiConnection, $this->aiModel,
            $cropSizes, $this->getVisibility(), $this->aiContext,
        );

        $queue = (array) ($this->config['queue'] ?? []);
        if ($queue['connection'] ?? null) {
            $job->onConnection($queue['connection']);
        }
        if ($queue['name'] ?? null) {
            $job->onQueue($queue['name']);
        }
        dispatch($job);

        return ['queued' => true];
    }
}
