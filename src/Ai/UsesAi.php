<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Tekkenking\Documan\Ai\Tasks\AiCheck;
use Tekkenking\Documan\Ai\Tasks\AiTask;
use Tekkenking\Documan\Ai\Tasks\Describe;
use Tekkenking\Documan\Ai\Tasks\Focus;
use Tekkenking\Documan\Ai\Tasks\SuggestName;
use Tekkenking\Documan\Ai\Tasks\Moderate;
use Tekkenking\Documan\DocumanException;

/**
 * The AI side of documan: what to ask about an image, which connection and
 * model to ask, and how the answer goes into the result.
 */
trait UsesAi
{
    use ChecksImages, ReadsText, ShapesFiles, RunsInBackground;

    /** @var array<string, AiTask> */
    private array $aiTasks = [];

    private ?string $aiConnection = null;

    private ?string $aiModel = null;

    private bool $aiSkipped = false;

    /**
     * Answer AI requests from tests without calling any provider.
     *
     * @param array<string, mixed> $answers Answers by task, such as ['describe' => ['alt' => '...']].
     */
    public static function fakeAi(array $answers = []): FakeAi
    {
        $fake = new FakeAi($answers);
        app()->instance(FakeAi::class, $fake);

        return $fake;
    }

    /**
     * Ask for alt text, a description and tags. Chain it before upload(),
     * or pass a stored file's base_name to describe that file now.
     *
     * @return static|array<string, mixed>
     */
    public function describe(?string $baseName = null): static|array
    {
        $this->assertAiEnabled();
        $this->aiTasks['describe'] = $this->describeTask();

        return $baseName === null ? $this : $this->analyzeStored($baseName);
    }

    /** Use this AI connection from config/documan.php for this call. */
    public function usingAi(string $connection): static
    {
        $this->aiConnection = $connection;

        return $this;
    }

    /** Use this model, over the connection's configured one, for this call. */
    public function usingModel(string $model): static
    {
        $this->aiModel = $model;

        return $this;
    }

    /** Skip every AI feature for this call, the automatic ones included. */
    public function withoutAi(): static
    {
        $this->aiSkipped = true;

        return $this;
    }

    /**
     * Run the AI features asked for on a file already stored on the disk.
     * Checks are reported here, never enforced: the file is already stored.
     *
     * @return array<string, mixed>
     */
    public function analyzeStored(string $baseName): array
    {
        $this->isDiskSet();
        $this->assertSafeStorageFileName($baseName);
        $tasks = $this->aiTasksToRun();
        if ($tasks === []) {
            throw new DocumanException('Ask for an AI feature first, such as ->describe().');
        }

        [$path] = $this->copyStreamToTempFile($this->openSourceStream((string) $this->getDisk(), $baseName), 'documan_ai_');

        try {
            return $this->runAi($path, $tasks, enforce: false);
        } finally {
            @unlink($path);
        }
    }

    /**
     * The 'ai' entry for an uploaded image, or null when nothing was asked.
     * A failed check throws UploadRejected unless on_failed_check is 'report'.
     *
     * @return array<string, mixed>|null
     */
    private function aiResultFor(string $imagePath): ?array
    {
        $tasks = $this->aiTasksToRun();

        return $tasks === [] ? null : $this->runAi($imagePath, $tasks, enforce: true);
    }

    /**
     * What was asked on the call, plus what runs automatically.
     *
     * @return array<string, AiTask>
     */
    private function aiTasksToRun(): array
    {
        if ($this->aiSkipped || !($this->aiSettings()['enabled'] ?? false)) {
            return [];
        }

        $tasks = $this->aiTasks;
        $auto = (array) ($this->aiSettings()['auto'] ?? []);
        if (($auto['describe'] ?? false) && !isset($tasks['describe'])) {
            $tasks['describe'] = $this->describeTask();
        }
        if (($auto['moderate'] ?? false) && !isset($tasks['moderate'])) {
            $tasks['moderate'] = Moderate::forSettings($this->aiSettings());
        }
        if (($auto['smart_crop'] ?? false) && $this->cropSizes() !== []) {
            $tasks['focus'] = new Focus();
        }
        if (($auto['suggest_name'] ?? false) && !isset($tasks['name'])) {
            $tasks['name'] = new SuggestName();
        }

        return $tasks;
    }

    /**
     * Ask the model and tidy each task's answer. A failure gives an 'error'
     * entry, or an exception when on_failure is 'throw', or when a check
     * that must be enforced could not run.
     *
     * @param array<string, AiTask> $tasks
     * @return array<string, mixed>
     */
    private function runAi(string $imagePath, array $tasks, bool $enforce): array
    {
        try {
            $result = (new ImageAnalyzer($this->aiSettings(), $this->defaultSizes))
                ->run($imagePath, $tasks, $this->aiConnection, $this->aiModel);
        } catch (\Throwable $e) {
            return $this->aiFailed($e, $tasks, $enforce);
        }

        if ($enforce) {
            $this->enforceChecks($tasks, $result);
        }

        return $result;
    }

    /**
     * What a failed analysis gives: an exception when on_failure is 'throw'
     * or a check must be enforced, else an 'error' entry. A PDF too long to
     * send is refused with its own reason.
     *
     * @param array<string, AiTask> $tasks
     * @return array{error: string}
     */
    private function aiFailed(\Throwable $e, array $tasks, bool $enforce): array
    {
        if (($this->aiSettings()['on_failure'] ?? 'continue') === 'throw') {
            throw $e instanceof DocumanException ? $e : new DocumanAiException('documan: the AI analysis failed: '.$e->getMessage(), 0, $e);
        }

        logger()->warning('documan: the AI analysis failed, so the upload has no AI result: '.$e->getMessage());
        if ($enforce && $this->rejectsFailedChecks($tasks)) {
            throw $e instanceof UploadRejected ? $e : UploadRejected::unchecked();
        }

        return ['error' => $e->getMessage()];
    }

    /**
     * Throw UploadRejected for the first check that failed.
     *
     * @param array<string, AiTask> $tasks
     * @param array<string, mixed> $result
     */
    private function enforceChecks(array $tasks, array $result): void
    {
        if (!$this->rejectsFailedChecks($tasks)) {
            return;
        }

        foreach ($tasks as $name => $task) {
            $message = $task instanceof AiCheck ? $task->failure((array) $result[$name]) : null;
            if ($message !== null) {
                throw new UploadRejected($message, $name, $result);
            }
        }
    }

    /**
     * The chosen sizes that crop, by the name each is stored under.
     *
     * @return array<string, array{width: int, height: int, crop?: bool}>
     */
    private function cropSizes(string $fileName = '', string $extension = ''): array
    {
        $sizes = [];
        foreach ($this->chosenSizes as $key => $size) {
            if (is_array($size) && ($size['crop'] ?? false) === true && $key !== 'original') {
                $sizes[$key.'_'.$fileName.'.'.$extension] = $size;
            }
        }

        return $sizes;
    }

    private function describeTask(): Describe
    {
        $settings = $this->aiSettings()['features']['describe'] ?? [];

        return new Describe((int) ($settings['alt_max_length'] ?? 125), (int) ($settings['max_tags'] ?? 10));
    }

    private function assertAiEnabled(): void
    {
        if (!($this->aiSettings()['enabled'] ?? false)) {
            throw new DocumanException("documan's AI features are off: set DOCUMAN_AI_ENABLED=true and an AI connection in config/documan.php.");
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function aiSettings(): array
    {
        return is_array($this->config['ai'] ?? null) ? $this->config['ai'] : [];
    }
}
