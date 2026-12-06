<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Drivers\LaravelAi;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/**
 * The agent documan prompts through the Laravel AI SDK. It is its own
 * class so an app's fakes of other agents don't catch documan's requests,
 * and a test can fake documan's alone with DocumanAgent::fake().
 */
final class DocumanAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /**
     * @param array<string, mixed> $jsonSchema The answer's shape, as documan builds it.
     */
    public function __construct(private string $rules, private array $jsonSchema)
    {
    }

    public function instructions(): string
    {
        return $this->rules;
    }

    public function schema(JsonSchema $schema): array
    {
        return SchemaConverter::properties($schema, $this->jsonSchema);
    }
}
