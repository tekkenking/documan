<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Tekkenking\Documan\Ai\Drivers\ClaudeDriver;
use Tekkenking\Documan\Ai\Drivers\LaravelAiDriver;
use Tekkenking\Documan\Ai\Drivers\OpenAiDriver;

/**
 * Picks the AI connection for a request, sends the image, and tries the
 * fallback connection when the first one fails.
 */
final class AiManager
{
    /**
     * @param array<string, mixed> $config The 'ai' section of config/documan.php.
     */
    public function __construct(private array $config)
    {
    }

    /**
     * @param string|null $connection The connection to use, or null for the default.
     * @param string|null $model A model for that connection, over its configured one.
     */
    public function analyze(AiPrompt $prompt, ?string $connection = null, ?string $model = null): AiAnswer
    {
        $first = $connection ?? (string) ($this->config['default'] ?? 'claude');
        $attempts = [[$first, $model]];
        $fallback = $this->config['fallback'] ?? null;
        if (is_string($fallback) && $fallback !== '' && $fallback !== $first) {
            $attempts[] = [$fallback, null];
        }

        $failure = null;
        foreach ($attempts as [$name, $override]) {
            try {
                $chosen = $override ?? $this->model($name);
                $driver = $this->driver($name);
                $data = $driver->analyze($prompt, $chosen);

                return new AiAnswer($data, $name, $chosen, $driver instanceof ReportsUsage ? $driver->lastUsage() : null);
            } catch (\Throwable $e) {
                $failure = $e;
            }
        }

        throw $failure instanceof DocumanAiException
            ? $failure
            : new DocumanAiException('documan: the AI connection failed: '.$failure->getMessage(), 0, $failure);
    }

    private function driver(string $name): AiDriver
    {
        if (app()->bound(FakeAi::class)) {
            return app(FakeAi::class);
        }

        $settings = $this->settings($name);
        $driver = $settings['driver'] ?? null;

        return match (true) {
            $driver === 'anthropic' => new ClaudeDriver($settings, $name),
            $driver === 'openai' => new OpenAiDriver($settings, $name),
            $driver === 'laravel-ai' => new LaravelAiDriver($settings, $name),
            is_string($driver) && is_subclass_of($driver, AiDriver::class) => new $driver($settings),
            default => throw new DocumanAiException("documan: the {$name} AI connection has no known driver: use 'anthropic', 'openai', 'laravel-ai', or a class implementing ".AiDriver::class.'.'),
        };
    }

    private function model(string $name): string
    {
        if (app()->bound(FakeAi::class)) {
            return (string) ($this->config['connections'][$name]['model'] ?? 'fake');
        }

        $model = $this->settings($name)['model'] ?? null;
        if (($model === null || $model === '') && ($this->settings($name)['driver'] ?? null) === 'laravel-ai') {
            //The Laravel AI SDK picks its provider's default model.
            return LaravelAiDriver::DEFAULT_MODEL;
        }
        if (!is_string($model) || $model === '') {
            throw new DocumanAiException("documan: set a model for the {$name} AI connection.");
        }

        return $model;
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(string $name): array
    {
        $settings = $this->config['connections'][$name] ?? null;
        if (!is_array($settings)) {
            throw new DocumanAiException("documan: there's no AI connection named '{$name}' in config/documan.php.");
        }

        return $settings;
    }
}
