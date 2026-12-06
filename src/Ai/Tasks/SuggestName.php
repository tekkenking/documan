<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

use Illuminate\Support\Str;

/**
 * A readable file name from what the file shows, such as
 * 'golden-retriever-catching-frisbee'. documan adds a short random ending
 * so names stay unique.
 */
final class SuggestName implements AiTask
{
    private const MAX_LENGTH = 60;

    public function name(): string
    {
        return 'name';
    }

    public function instructions(): string
    {
        return "name: a short file name of three to six plain words saying what the file shows, such as "
            ."'golden retriever catching frisbee' or 'electricity bill'. Never include a person's name, an ID or "
            .'account number, an address, a date of birth or any other personal detail, even when the file shows one.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['words' => ['type' => 'string']],
            'required' => ['words'],
            'additionalProperties' => false,
        ];
    }

    public function result(array $answer): array
    {
        //Digits are dropped too, as a number in a name may be one it was told to leave out.
        $slug = Str::slug((string) preg_replace('/\d+/', ' ', Str::ascii((string) ($answer['words'] ?? ''))));
        if (strlen($slug) > self::MAX_LENGTH) {
            $slug = rtrim(substr($slug, 0, (int) strrpos(substr($slug, 0, self::MAX_LENGTH + 1), '-')), '-');
        }

        return ['suggested' => $slug === '' ? null : $slug];
    }

    public function example(): array
    {
        return ['words' => 'test image'];
    }
}
