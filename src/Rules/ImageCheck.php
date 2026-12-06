<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Tekkenking\Documan\Ai\ImageAnalyzer;
use Tekkenking\Documan\Ai\Tasks\AiCheck;
use Tekkenking\Documan\Ai\Tasks\AiTask;
use Tekkenking\Documan\Ai\Tasks\Moderate;
use Tekkenking\Documan\Ai\Tasks\Readable;
use Tekkenking\Documan\Ai\Tasks\Verify;
use Tekkenking\Documan\DocumanException;

/**
 * Checks an uploaded image with AI during validation, so a failing image
 * gets a normal validation error and is never stored:
 *
 *   'licence' => ['required', 'image', Documan::rule()->verifyIf('a driver licence')->readable()],
 *
 * When the AI can't be reached the image fails: it is never accepted unchecked.
 */
final class ImageCheck implements ValidationRule
{
    /** @var array<string, AiTask> */
    private array $tasks = [];

    private ?string $connection = null;

    private ?string $model = null;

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
        $path = $this->imagePath($value);
        if ($path === null) {
            $fail('The :attribute must be an image.');

            return;
        }

        try {
            $result = (new ImageAnalyzer($this->settings(), (array) config('documan.defaultImageSizes', [])))
                ->run($path, $this->tasks, $this->connection, $this->model);
        } catch (\Throwable $e) {
            logger()->warning('documan: an image check could not run, so the image was refused: '.$e->getMessage());
            $fail('The :attribute could not be checked right now. Please try again.');

            return;
        }

        foreach ($this->tasks as $name => $task) {
            $message = $task instanceof AiCheck ? $task->failure((array) $result[$name]) : null;
            if ($message !== null) {
                $fail($message);

                return;
            }
        }
    }

    /**
     * The local path of an uploaded image small enough to decode safely.
     */
    private function imagePath(mixed $value): ?string
    {
        $path = $value instanceof UploadedFile && $value->isValid() ? $value->getRealPath() : false;
        $size = is_string($path) ? @getimagesize($path) : false;
        if ($size === false || $size[0] <= 0 || $size[1] <= 0) {
            return null;
        }

        $maxPixels = (int) config('documan.maxImagePixels', 40000000);

        return $maxPixels > 0 && $size[0] > intdiv($maxPixels, $size[1]) ? null : $path;
    }

    private function assertUsable(): void
    {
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
