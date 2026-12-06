<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Tekkenking\Documan\Ai\ImageAnalyzer;
use Tekkenking\Documan\Ai\PdfForAi;
use Tekkenking\Documan\Ai\Tasks\AiCheck;
use Tekkenking\Documan\Ai\Tasks\AiTask;
use Tekkenking\Documan\Ai\Tasks\Find;
use Tekkenking\Documan\Ai\Tasks\Moderate;
use Tekkenking\Documan\Ai\Tasks\NotExpired;
use Tekkenking\Documan\Ai\Tasks\Readable;
use Tekkenking\Documan\Ai\Tasks\Verify;
use Tekkenking\Documan\Ai\UploadRejected;
use Tekkenking\Documan\DocumanException;

/**
 * Checks an uploaded image or PDF with AI during validation, so a failing
 * file gets a normal validation error and is never stored:
 *
 *   'licence' => ['required', Documan::rule()->verifyIf('a driver licence')->find($name)->notExpired()],
 *
 * When the AI can't be reached the file fails: it is never accepted unchecked.
 * notDuplicateOf() is checked first, with no AI, so a copy costs no request.
 */
final class FileCheck implements ValidationRule
{
    /** @var array<string, AiTask> */
    private array $tasks = [];

    private ?string $connection = null;

    private ?string $model = null;

    /** @var list<string|null>|null The fingerprints to refuse, or null when not asked. */
    private ?array $duplicateOf = null;

    public function verifyIf(string ...$claims): self
    {
        $current = $this->tasks['verify'] ?? null;
        $this->tasks['verify'] = $current instanceof Verify ? $current->with($claims) : new Verify($claims);

        return $this;
    }

    /**
     * @param array<int, string>|null $block
     */
    public function moderate(?array $block = null): self
    {
        $this->tasks['moderate'] = Moderate::forSettings($this->settings(), $block);

        return $this;
    }

    public function readable(): self
    {
        $this->tasks['readable'] = new Readable();

        return $this;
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
        $this->tasks['expiry'] = new NotExpired($minDays);

        return $this;
    }

    /**
     * Refuse an image that matches any of these fingerprints. Checked
     * before the AI, with no AI, so it also works with AI off.
     *
     * @param iterable<int, string|null> $fingerprints
     */
    public function notDuplicateOf(iterable $fingerprints): self
    {
        foreach ($fingerprints as $fingerprint) {
            $this->duplicateOf[] = $fingerprint;
        }
        $this->duplicateOf ??= [];

        return $this;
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

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $this->assertUsable();
        if ($this->failsAsDuplicate($attribute, $value, $fail) || $this->tasks === []) {
            return;
        }

        $path = $this->checkablePath($value);
        if ($path === null) {
            $fail('The :attribute must be an image or a PDF.');

            return;
        }

        $message = $this->firstFailure($path);
        if ($message !== null) {
            $fail($message);
        }
    }

    private function failsAsDuplicate(string $attribute, mixed $value, Closure $fail): bool
    {
        if ($this->duplicateOf === null) {
            return false;
        }

        $failed = false;
        (new NotDuplicate($this->duplicateOf))->validate($attribute, $value, function (string $message, ?string $translate = null) use ($fail, &$failed) {
            $failed = true;

            return $fail($message, $translate);
        });

        return $failed;
    }

    /**
     * Why the file fails, or null when every check passes.
     */
    private function firstFailure(string $path): ?string
    {
        try {
            $result = (new ImageAnalyzer($this->settings(), (array) config('documan.defaultImageSizes', [])))
                ->run($path, $this->tasks, $this->connection, $this->model);
        } catch (UploadRejected $e) {
            return $e->getMessage();
        } catch (\Throwable $e) {
            logger()->warning('documan: a file check could not run, so the file was refused: '.$e->getMessage());

            return 'The :attribute could not be checked right now. Please try again.';
        }

        foreach ($this->tasks as $name => $task) {
            $message = $task instanceof AiCheck ? $task->failure((array) $result[$name]) : null;
            if ($message !== null) {
                return $message;
            }
        }

        return null;
    }

    /**
     * The local path of an uploaded PDF, or of an image small enough to
     * decode safely.
     */
    private function checkablePath(mixed $value): ?string
    {
        $path = $value instanceof UploadedFile && $value->isValid() ? $value->getRealPath() : false;
        if (!is_string($path)) {
            return null;
        }
        if (PdfForAi::isPdf($path)) {
            return $path;
        }

        $size = @getimagesize($path);
        if ($size === false || $size[0] <= 0 || $size[1] <= 0) {
            return null;
        }
        $maxPixels = (int) config('documan.maxImagePixels', 40000000);

        return $maxPixels > 0 && $size[0] > intdiv($maxPixels, $size[1]) ? null : $path;
    }

    /**
     * @param array<int, string> $texts
     */
    private function addFind(array $texts, bool $exact): self
    {
        $current = $this->tasks['find'] ?? null;
        $this->tasks['find'] = $current instanceof Find ? $current->with($texts, $exact) : Find::of($texts, $exact);

        return $this;
    }

    private function assertUsable(): void
    {
        if ($this->tasks === [] && $this->duplicateOf !== null) {
            return;
        }
        if (!($this->settings()['enabled'] ?? false)) {
            throw new DocumanException("documan's AI features are off: set DOCUMAN_AI_ENABLED=true and an AI connection in config/documan.php.");
        }
        if ($this->tasks === []) {
            throw new DocumanException('Add a check to the rule, such as Documan::rule()->verifyIf(\'a driver licence\').');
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
