<?php

declare(strict_types=1);

namespace Tekkenking\Documan;

/**
 * The file types documan recognises by content, grouped by kind, and a
 * list of extensions sorted into those kinds. Used to set the allowed
 * types at run time, in place of the config's allowedFileExtensions.
 */
final class FileTypes
{
    /**
     * Every type documan recognises by content, by kind: the package's own
     * allowedFileExtensions.
     *
     * @return array<string, list<string>>
     */
    public static function all(): array
    {
        return (require __DIR__.'/../config/documan.php')['allowedFileExtensions'];
    }

    /**
     * A format's usual name: '.JPEG' and 'jpeg' give 'jpg'.
     */
    public static function format(string $format): string
    {
        $format = strtolower(ltrim(trim($format), '.'));

        return $format === 'jpeg' ? 'jpg' : $format;
    }

    /**
     * The extensions given, sorted into their kinds: ['jpg', 'pdf'] gives
     * ['image' => ['jpg'], 'pdf' => ['pdf']].
     *
     * @param array<int, string|array<int, string>> $extensions Strings, or arrays of them.
     * @return array<string, list<string>>
     */
    public static function grouped(array $extensions): array
    {
        $kindOf = [];
        foreach (self::all() as $kind => $known) {
            $kindOf += array_fill_keys($known, $kind);
        }

        $grouped = [];
        foreach (array_merge(...array_map(fn ($e) => (array) $e, $extensions)) as $extension) {
            $extension = strtolower(ltrim((string) $extension, '.'));
            $kind = $kindOf[$extension] ?? throw new DocumanException(
                "documan can't recognise '{$extension}' files by their content. To accept them in an upload, use addExtension()."
            );
            $grouped[$kind][] = $extension;
        }

        return $grouped;
    }
}
