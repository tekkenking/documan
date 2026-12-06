<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

/**
 * One thing documan asks the model to do with an image. Every task a call
 * asks for goes into a single request, so the image is sent once.
 */
interface AiTask
{
    /** The key the task's answer has in the request and in the result. */
    public function name(): string;

    /** What the model should do, in plain words. */
    public function instructions(): string;

    /**
     * The JSON schema of the task's answer.
     *
     * @return array<string, mixed>
     */
    public function schema(): array;

    /**
     * The answer tidied for the upload result.
     *
     * @param array<string, mixed> $answer
     * @return array<string, mixed>
     */
    public function result(array $answer): array;

    /**
     * An answer that passes, which Documan::fakeAi() gives when a test
     * sets none. Never sent to a provider.
     *
     * @return array<string, mixed>
     */
    public function example(): array;
}
