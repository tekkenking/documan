<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Tekkenking\Documan\FileTypes;
use Tekkenking\Documan\ImageResizer;

/**
 * Validates that an uploaded file is of a kind documan accepts, judged by
 * its content: image, pdf, document, excel or powerpoint. Only the types
 * listed in the config's allowedFileExtensions pass, so a file this rule
 * accepts is one upload() will store. extensions() replaces that list for
 * one rule; give the upload the same list.
 *
 * Usage:
 *   'avatar' => ['required', Documan::fileType('image')],
 *   'report' => ['required', Documan::fileType('pdf', 'document')],
 *   'any'    => ['required', Documan::fileType()],
 *   'photo'  => ['required', Documan::fileType('image')->extensions('jpg', 'png', 'avif')],
 */
class DocumanFile implements ValidationRule
{
    /** The kinds documan recognises by content. */
    private const GROUPS = ['image', 'excel', 'document', 'powerpoint', 'pdf'];

    /** @var list<string>|null The kinds asked for, or null for every kind the config allows. */
    private ?array $groups;

    /** @var array<string, list<string>>|null Set by extensions(), in place of the config's list. */
    private ?array $extensions = null;

    /**
     * @param string|array<string>|null $groups  Restrict to specific groups (e.g. 'image', ['pdf', 'document']).
     *                                           Pass null/empty to allow every group in the config.
     */
    public function __construct(string|array|null $groups = null)
    {
        $this->groups = $groups === null || $groups === [] ? null : array_values((array) $groups);
    }

    /**
     * Allow these extensions instead of the config's allowedFileExtensions,
     * for this rule only: ->extensions('jpg', 'png', 'avif'). The file's
     * content must still match.
     *
     * @param string|array<int, string> ...$extensions
     */
    public function extensions(string|array ...$extensions): static
    {
        $this->extensions = FileTypes::grouped($extensions);

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!$value instanceof UploadedFile) {
            $fail("The :attribute must be an uploaded file.");
            return;
        }

        $mimeType = (string) $value->getMimeType();
        $group = documan_mime_group($mimeType);
        $allowed = $this->allowedExtensions();
        $groups = $this->groups ?? array_values(array_intersect(self::GROUPS, array_keys($allowed)));
        $listed = array_intersect(documan_extensions_for_mime($mimeType), $allowed[$group] ?? []) !== [];

        if ($group === null || !in_array($group, $groups, true) || !$listed) {
            $fail('The :attribute must be a valid file type. Allowed types: '.implode(', ', $groups).'.');

            return;
        }

        //A HEIC is turned into a JPEG on upload, which needs Imagick with HEIC support.
        if (in_array($mimeType, ['image/heic', 'image/heif'], true) && !ImageResizer::engineReads('heic')) {
            $fail('The :attribute is a HEIC photo, which can\'t be opened here. Please upload it as a JPEG or PNG.');
        }
    }

    /**
     * The list from extensions(), else the config's allowedFileExtensions,
     * else the package's own when the app's config has none.
     *
     * @return array<string, list<string>>
     */
    private function allowedExtensions(): array
    {
        $allowed = $this->extensions ?? config('documan.allowedFileExtensions');

        return is_array($allowed) ? $allowed : FileTypes::all();
    }
}
