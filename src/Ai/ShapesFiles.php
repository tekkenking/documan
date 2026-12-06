<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Illuminate\Support\Str;
use Tekkenking\Documan\Ai\Tasks\Ask;
use Tekkenking\Documan\Ai\Tasks\Redact;
use Tekkenking\Documan\Ai\Tasks\SuggestName;

/**
 * AI features that shape what is stored: readable file names, your own
 * questions, and a copy with sensitive parts blacked out.
 */
trait ShapesFiles
{
    /**
     * Store the file under a readable name from what it shows, such as
     * golden-retriever-catching-frisbee-a8f3k2.jpg.
     */
    public function suggestName(): static
    {
        $this->assertAiEnabled();
        $this->aiTasks['name'] = new SuggestName();

        return $this;
    }

    /**
     * Ask your own question. The answer is in ['ai']['ask'][$question],
     * or null when the file doesn't show it.
     *
     * @param string $type 'text', 'number', 'boolean' or 'list'.
     */
    public function ask(string $question, string $type = 'text'): static
    {
        $this->assertAiEnabled();
        $current = $this->aiTasks['ask'] ?? null;
        $this->aiTasks['ask'] = $current instanceof Ask ? $current->with($question, $type) : new Ask([trim($question) => $type]);

        return $this;
    }

    /**
     * Also store a copy with these blacked out, such as ['card number',
     * 'signature', 'faces'], named redacted_{base_name}. Best effort: check
     * the copy before relying on it.
     *
     * @param array<int, string> $kinds
     */
    public function redact(array $kinds): static
    {
        $this->assertAiEnabled();
        $this->aiTasks['redact'] = new Redact($kinds);

        return $this;
    }

    /**
     * The name to store under: the AI's suggestion with a random ending,
     * or the random name already chosen.
     *
     * @param array<string, mixed>|null $ai
     */
    private function nameFromAi(?array $ai, string $fileName): string
    {
        $suggested = $ai['name']['suggested'] ?? null;

        return is_string($suggested) && $suggested !== '' ? $suggested.'-'.Str::lower(Str::random(6)) : $fileName;
    }
}
