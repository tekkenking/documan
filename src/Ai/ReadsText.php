<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

use Tekkenking\Documan\Ai\Tasks\Extract;
use Tekkenking\Documan\Ai\Tasks\Find;
use Tekkenking\Documan\Ai\Tasks\NotExpired;

/**
 * Reading text off an image or PDF. The model copies the text out; PHP
 * decides whether it matches, so a check never rests on the model agreeing.
 */
trait ReadsText
{
    /**
     * Read the fields named, such as ['name', 'expiry date'], into
     * ['ai']['extract'], or all the readable text when none are named.
     *
     * @param array<int, string> $fields
     */
    public function extract(array $fields = []): static
    {
        $this->assertAiEnabled();
        $this->aiTasks['extract'] = new Extract($fields);

        return $this;
    }

    /**
     * Require each piece of text to be on the file, such as a name. Capitals,
     * accents and spacing don't matter, and one misread letter is allowed
     * in a long word; anything with a digit must match exactly.
     */
    public function find(string ...$texts): static
    {
        return $this->addFind($texts, false);
    }

    /** As find(), with no misread letters allowed. */
    public function findExact(string ...$texts): static
    {
        return $this->addFind($texts, true);
    }

    /**
     * Require the file to show an expiry date that has not passed, with at
     * least $minDays still to go.
     */
    public function notExpired(int $minDays = 0): static
    {
        $this->assertAiEnabled();
        $this->aiTasks['expiry'] = new NotExpired($minDays);

        return $this;
    }

    /**
     * @param array<int, string> $texts
     */
    private function addFind(array $texts, bool $exact): static
    {
        $this->assertAiEnabled();
        $current = $this->aiTasks['find'] ?? null;
        $this->aiTasks['find'] = $current instanceof Find ? $current->with($texts, $exact) : Find::of($texts, $exact);

        return $this;
    }
}
