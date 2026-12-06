<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Tests;

use Tekkenking\Documan\DocumanServiceProvider;

abstract class TestCase extends \Orchestra\Testbench\TestCase
{
    protected function getPackageProviders($app): array
    {
        //The Laravel AI SDK is optional; its driver's tests run when it is installed.
        $optional = class_exists(\Laravel\Ai\AiServiceProvider::class) ? [\Laravel\Ai\AiServiceProvider::class] : [];

        return array_merge([DocumanServiceProvider::class], $optional);
    }
}
