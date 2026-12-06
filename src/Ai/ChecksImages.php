<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Tekkenking\Documan\Ai\Tasks\AiCheck;
use Tekkenking\Documan\Ai\Tasks\AiTask;
use Tekkenking\Documan\Ai\Tasks\Classify;
use Tekkenking\Documan\Ai\Tasks\Moderate;
use Tekkenking\Documan\Ai\Tasks\Readable;
use Tekkenking\Documan\Ai\Tasks\Verify;
use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\Rules\ImageCheck;

/**
 * Yes-or-no checks on an uploaded image. Every check asked for, and
 * describe(), go to the model in one request.
 */
trait ChecksImages
{
    private ?string $failedCheckMode = null;

    /**
     * A validation rule that runs these checks before anything is stored:
     * 'photo' => ['required', 'image', Documan::rule()->verifyIf('a driver licence')].
     */
    public static function rule(): ImageCheck
    {
        return new ImageCheck();
    }

    /**
     * Require the image to be or show each of these, such as 'a driver
     * licence' or 'the whole card is visible'.
     */
    public function verifyIf(string ...$claims): static
    {
        $this->assertAiEnabled();
        $current = $this->aiTasks['verify'] ?? null;
        $this->aiTasks['verify'] = $current instanceof Verify ? $current->with($claims) : new Verify($claims);

        return $this;
    }

    /**
     * Refuse images with unsuitable content. $block names the categories
     * that fail; the default comes from ai.features.moderate.block.
     *
     * @param array<int, string>|null $block
     */
    public function moderate(?array $block = null): static
    {
        $this->assertAiEnabled();
        $this->aiTasks['moderate'] = Moderate::forSettings($this->aiSettings(), $block);

        return $this;
    }

    /** Refuse images that are blurry, dark, cut off, or have text that can't be read. */
    public function readable(): static
    {
        $this->assertAiEnabled();
        $this->aiTasks['readable'] = new Readable();

        return $this;
    }

    /**
     * Pick the label that fits the image best, into ['ai']['classify']['label'].
     *
     * @param array<int, string> $labels
     */
    public function classify(array $labels): static
    {
        $this->assertAiEnabled();
        $this->aiTasks['classify'] = new Classify($labels);

        return $this;
    }

    /**
     * 'reject' stops an upload that fails a check; 'report' stores it and
     * puts the outcome in ['ai']. Overrides ai.on_failed_check.
     */
    public function onFailedCheck(string $mode): static
    {
        if (!in_array($mode, ['reject', 'report'], true)) {
            throw new DocumanException("onFailedCheck() takes 'reject' or 'report'.");
        }
        $this->failedCheckMode = $mode;

        return $this;
    }

    /**
     * A file that is not an image can't pass the checks asked for, so it is
     * refused rather than stored unchecked. Only checks asked for on the
     * call count: automatic moderation is for images, and documents pass.
     */
    private function assertNoChecksForDocument(): void
    {
        if (!$this->aiSkipped && $this->rejectsFailedChecks($this->aiTasks)) {
            throw ImageRejected::notAnImage();
        }
    }

    /**
     * @param array<string, AiTask> $tasks
     */
    private function rejectsFailedChecks(array $tasks): bool
    {
        $mode = $this->failedCheckMode ?? (string) ($this->aiSettings()['on_failed_check'] ?? 'reject');
        $checks = array_filter($tasks, fn (AiTask $task) => $task instanceof AiCheck);

        return $mode === 'reject' && $checks !== [];
    }
}
