<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai;

/**
 * Reads a PDF to send to the model, refusing one too long to check. A PDF
 * is sent as it is: Claude and GPT both read PDFs directly.
 */
final class PdfForAi
{
    public static function isPdf(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $start = (string) fread($handle, 1024);
        fclose($handle);

        return str_contains($start, '%PDF-');
    }

    /**
     * @throws UploadRejected When the PDF has more pages or bytes than allowed.
     */
    public static function read(string $path, int $maxPages, int $maxBytes): string
    {
        $size = (int) @filesize($path);
        if ($maxBytes > 0 && $size > $maxBytes) {
            throw new UploadRejected('This PDF is too large to check. Please upload a smaller file.');
        }

        $bytes = (string) file_get_contents($path);
        $pages = self::pageCount($bytes);
        if ($maxPages > 0 && $pages > $maxPages) {
            throw new UploadRejected("This PDF is too long to check. Please upload at most {$maxPages} pages.");
        }

        return $bytes;
    }

    /**
     * The pages the PDF declares. A PDF that packs its page objects into
     * compressed streams counts as 0, and is held to the byte limit only.
     */
    public static function pageCount(string $bytes): int
    {
        return (int) preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $bytes);
    }
}
