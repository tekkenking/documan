<?php

namespace Tekkenking\Documan\Interface;

use Illuminate\Http\UploadedFile;

interface ExternalUpload
{
    /**
     * @param array<string, array{width: int, height: int|null, crop?: bool}> $sizes The sizes asked
     *        for, such as ['medium' => ['width' => 800, 'height' => 800]], empty when none were.
     * @return array|bool One result, a list of them, or false to use documan's own upload.
     */
    public function externalUpload(UploadedFile|array $file, array $sizes = []): array|bool;

    public function forDocuman(array $assets): string|array;
}
