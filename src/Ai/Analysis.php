<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Illuminate\Support\Str;
use Tekkenking\Documan\Ai\Results\AiResult;
use Tekkenking\Documan\Ai\Tasks\AiCheck;
use Tekkenking\Documan\Ai\Tasks\AiTask;
use Tekkenking\Documan\Ai\Tasks\Ask;
use Tekkenking\Documan\Ai\Tasks\Classify;
use Tekkenking\Documan\Ai\Tasks\Describe;
use Tekkenking\Documan\Ai\Tasks\Extract;
use Tekkenking\Documan\Ai\Tasks\Find;
use Tekkenking\Documan\Ai\Tasks\Focus;
use Tekkenking\Documan\Ai\Tasks\Moderate;
use Tekkenking\Documan\Ai\Tasks\NotExpired;
use Tekkenking\Documan\Ai\Tasks\Readable;
use Tekkenking\Documan\Ai\Tasks\Redact;
use Tekkenking\Documan\Ai\Tasks\SuggestName;
use Tekkenking\Documan\Ai\Tasks\Verify;
use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\LocalFile;

/**
 * Every AI feature, on a file documan doesn't store: an upload you keep
 * with another package, a file on disk, or a Spatie Media Library item.
 * Chain what you want, then run() asks once and returns the answers.
 * Nothing is stored, except the blacked-out copy redact() asks for.
 */
final class Analysis
{
    /** @var array<string, AiTask> */
    private array $tasks = [];

    private ?string $connection = null;

    private ?string $model = null;

    private string $failedCheckMode = 'report';

    public function __construct(private mixed $file)
    {
    }

    public function describe(): self
    {
        $settings = $this->settings()['features']['describe'] ?? [];

        return $this->add('describe', new Describe((int) ($settings['alt_max_length'] ?? 125), (int) ($settings['max_tags'] ?? 10)));
    }

    public function verifyIf(string ...$claims): self
    {
        $current = $this->tasks['verify'] ?? null;

        return $this->add('verify', $current instanceof Verify ? $current->with($claims) : new Verify($claims));
    }

    /**
     * @param array<int, string>|null $block
     */
    public function moderate(?array $block = null): self
    {
        return $this->add('moderate', Moderate::forSettings($this->settings(), $block));
    }

    public function readable(): self
    {
        return $this->add('readable', new Readable());
    }

    /**
     * @param array<int, string> $labels
     */
    public function classify(array $labels): self
    {
        return $this->add('classify', new Classify($labels));
    }

    /**
     * @param array<int, string> $fields
     */
    public function extract(array $fields = []): self
    {
        return $this->add('extract', new Extract($fields));
    }

    public function find(string ...$texts): self
    {
        return $this->addFind($texts, false);
    }

    public function findExact(string ...$texts): self
    {
        return $this->addFind($texts, true);
    }

    public function notExpired(int $minDays = 0): self
    {
        return $this->add('expiry', new NotExpired($minDays));
    }

    /**
     * @param string $type 'text', 'number', 'boolean' or 'list'.
     */
    public function ask(string $question, string $type = 'text'): self
    {
        $current = $this->tasks['ask'] ?? null;

        return $this->add('ask', $current instanceof Ask ? $current->with($question, $type) : new Ask([trim($question) => $type]));
    }

    /** A readable file name, in ['name']['file_name'], such as 'red-bicycle-a8f3k2.jpg'. */
    public function suggestName(): self
    {
        return $this->add('name', new SuggestName());
    }

    /**
     * The point to crop around, in ['focus']: 'x' and 'y' as fractions of the
     * width and height, and 'left' and 'top' in pixels of the upright image.
     */
    public function focus(): self
    {
        return $this->add('focus', new Focus());
    }

    /**
     * Also save a copy with these blacked out, such as ['card number', 'faces'].
     * Its local path is in ['redact']['path']: move it where it belongs.
     *
     * @param array<int, string> $kinds
     */
    public function redact(array $kinds): self
    {
        return $this->add('redact', new Redact($kinds));
    }

    public function usingAi(string $connection): self
    {
        $this->connection = $connection;

        return $this;
    }

    public function usingModel(string $model): self
    {
        $this->model = $model;

        return $this;
    }

    /**
     * 'report' (the default) puts each check's outcome in the answers;
     * 'reject' throws UploadRejected, a 422, for the first check that fails.
     */
    public function onFailedCheck(string $mode): self
    {
        if (!in_array($mode, ['reject', 'report'], true)) {
            throw new DocumanException("onFailedCheck() takes 'reject' or 'report'.");
        }
        $this->failedCheckMode = $mode;

        return $this;
    }

    /**
     * Ask the model, once, for everything chained.
     *
     * @return AiResult The answers, as an upload's ['ai'] holds them.
     */
    public function run(): AiResult
    {
        $this->assertReady();
        $file = LocalFile::from($this->file);

        try {
            if (!$file->isCheckable()) {
                throw $this->rejects() ? UploadRejected::notCheckable() : new DocumanException('Only images and PDFs can be analysed.');
            }

            return new AiResult($this->finishAnswers($this->answersFor($file->path), $file));
        } finally {
            $file->release();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function answersFor(string $path): array
    {
        try {
            $answers = (new ImageAnalyzer($this->settings(), (array) config('documan.defaultImageSizes', [])))
                ->run($path, $this->tasks, $this->connection, $this->model);
        } catch (\Throwable $e) {
            if ($this->rejects()) {
                throw $e instanceof UploadRejected ? $e : UploadRejected::unchecked();
            }

            throw $e instanceof DocumanException ? $e : new DocumanAiException('documan: the AI analysis failed: '.$e->getMessage(), 0, $e);
        }

        foreach ($this->rejects() ? $this->tasks : [] as $name => $task) {
            $message = $task instanceof AiCheck ? $task->failure((array) $answers[$name]) : null;
            if ($message !== null) {
                throw new UploadRejected($message, $name, $answers);
            }
        }

        return $answers;
    }

    /**
     * Add the file name and the blacked-out copy, which need the file itself.
     *
     * @param array<string, mixed> $answers
     * @return array<string, mixed>
     */
    private function finishAnswers(array $answers, LocalFile $file): array
    {
        if (isset($answers['name']) && is_array($answers['name'])) {
            $words = $answers['name']['suggested'] ?? null;
            $answers['name']['file_name'] = is_string($words) && $words !== ''
                ? $words.'-'.Str::lower(Str::random(6)).'.'.$file->extension()
                : null;
        }
        $size = isset($answers['focus']) ? $file->uprightSize() : null;
        if ($size !== null) {
            $answers['focus'] += ['left' => (int) round($answers['focus']['x'] * $size[0]), 'top' => (int) round($answers['focus']['y'] * $size[1])];
        }
        if (isset($answers['redact']) && is_array($answers['redact'])) {
            $answers['redact']['path'] = $file->isImage() ? $this->saveRedacted($file, (array) ($answers['redact']['areas'] ?? [])) : null;
        }

        return $answers;
    }

    /**
     * @param array<int, array{x: float, y: float, width: float, height: float}> $areas
     */
    private function saveRedacted(LocalFile $file, array $areas): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'redacted-'.Str::lower(Str::random(12)).'.'.$file->extension();
        $padding = (float) ($this->settings()['features']['redact']['padding'] ?? 0.02);
        (new Redactor())->saveAs($file->path, $path, $areas, $padding);

        return $path;
    }

    private function add(string $name, AiTask $task): self
    {
        $this->tasks[$name] = $task;

        return $this;
    }

    /**
     * @param array<int, string> $texts
     */
    private function addFind(array $texts, bool $exact): self
    {
        $current = $this->tasks['find'] ?? null;

        return $this->add('find', $current instanceof Find ? $current->with($texts, $exact) : Find::of($texts, $exact));
    }

    private function rejects(): bool
    {
        return $this->failedCheckMode === 'reject'
            && array_filter($this->tasks, fn (AiTask $task) => $task instanceof AiCheck) !== [];
    }

    private function assertReady(): void
    {
        if (!($this->settings()['enabled'] ?? false)) {
            throw new DocumanException("documan's AI features are off: set DOCUMAN_AI_ENABLED=true and an AI connection in config/documan.php.");
        }
        if ($this->tasks === []) {
            throw new DocumanException('Ask for something first, such as Documan::analyze($file)->describe()->run().');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        return (array) config('documan.ai', []);
    }
}
