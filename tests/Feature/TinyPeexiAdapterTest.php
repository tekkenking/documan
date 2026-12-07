<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tekkenking\Documan\ExternalProviders\TinyPeexi\ShowAdapter;
use Tekkenking\Documan\ExternalProviders\TinyPeexi\UploadAdapter;
use Tekkenking\Documan\UploadResult;

/*
|--------------------------------------------------------------------------
| The bundled TinyPeexi adapters
|
| TinyPeexi isn't a dependency of documan. The tests that need it load it
| from TINYPEEXI_SRC, a checkout of tekkenking/laravel_tiny_peexi, and are
| skipped without it.
|--------------------------------------------------------------------------
*/

function tinyPeexiAvailable(): bool
{
    $src = getenv('TINYPEEXI_SRC');
    if (!is_string($src) || !is_dir("{$src}/src")) {
        return false;
    }

    spl_autoload_register(function (string $class) use ($src) {
        $prefix = 'Tekkenking\\TinyPeexi\\';
        if (str_starts_with($class, $prefix)) {
            $file = "{$src}/src/".str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
            if (is_file($file)) {
                require_once $file;
            }
        }
    });
    require_once "{$src}/src/helpers.php";

    return true;
}

/** An asset as TinyPeexi 2.0 returns it. */
function tinyAsset(int $n): object
{
    return (object) ['sha' => str_repeat((string) $n, 64), 'id' => "asset-{$n}", 'tenant' => 'acme', 'status' => 'queued', 'origKey' => "k{$n}"];
}

it('passes each upload\'s reference through with its sha', function () {
    $adapter = new UploadAdapter();

    expect($adapter->forDocuman([tinyAsset(1)]))->toBe([
        'base_name' => str_repeat('1', 64), 'asset_id' => 'asset-1', 'tenant' => 'acme', 'status' => 'queued', 'provider' => 'tinypeexi',
    ])->and($adapter->forDocuman([tinyAsset(1), tinyAsset(2)]))->toHaveCount(2)
        ->and($adapter->forDocuman([tinyAsset(1), tinyAsset(2)])[1]['asset_id'])->toBe('asset-2');
});

it('still works with TinyPeexi 1.x, whose assets carry only the sha', function () {
    expect((new UploadAdapter())->forDocuman([(object) ['sha' => 'abc']]))->toBe(['base_name' => 'abc', 'provider' => 'tinypeexi']);
});

describe('with the real TinyPeexi package', function () {
    beforeEach(function () {
        if (!tinyPeexiAvailable()) {
            $this->markTestSkipped('Set TINYPEEXI_SRC to a tekkenking/laravel_tiny_peexi checkout to run these.');
        }
        app()->register(\Tekkenking\TinyPeexi\TinyPeexiServiceProvider::class);
        config()->set('tinypeexi', array_merge(config('tinypeexi'), [
            'api_url' => 'https://api.tinypeexi.test', 'delivery_url' => 'https://cdn.tinypeexi.test',
            'tenant_slug' => 'acme', 'api_key' => 'key',
        ]));
        $config = require __DIR__.'/../../config/documan.php';
        $config['externalAdapter'] = ['enabled' => true, 'adapter' => ['upload' => UploadAdapter::class, 'show' => ShowAdapter::class]];
        config()->set('documan', $config);
        Http::preventStrayRequests();
        Http::fake(['api.tinypeexi.test/v1/assets' => Http::response([[
            'id' => '11111111-2222-4333-8444-555555555555', 'tenant' => 'acme',
            'sha256' => str_repeat('a', 64), 'status' => 'queued', 'orig_key' => 'acme/1',
        ]])]);
    });

    it('gives the reference in meta when uploads return objects', function () {
        config()->set('documan.defaultReturn', 'object');

        $result = documan()->upload_without_request(UploadedFile::fake()->image('photo.jpg', 20, 20));

        expect($result)->toBeInstanceOf(UploadResult::class)
            ->and($result->baseName)->toBe(str_repeat('a', 64))
            ->and($result->meta)->toBe(['asset_id' => '11111111-2222-4333-8444-555555555555', 'tenant' => 'acme', 'status' => 'queued', 'provider' => 'tinypeexi']);
    });

    it('gives the reference as keys in array mode', function () {
        $result = documan()->upload_without_request(UploadedFile::fake()->image('photo.jpg', 20, 20));

        expect($result['base_name'])->toBe(str_repeat('a', 64))
            ->and($result['asset_id'])->toBe('11111111-2222-4333-8444-555555555555');
    });

    it('fills the links, the same as show() gives them', function () {
        config()->set('documan.defaultReturn', 'object');
        $sha = str_repeat('a', 64);
        $id = '11111111-2222-4333-8444-555555555555';

        $result = documan()->medium()->thumbnail()->upload_without_request(UploadedFile::fake()->image('photo.jpg', 20, 20));

        expect($result->link())->toBe("https://cdn.tinypeexi.test/m/acme/{$sha}/original?asset_id={$id}")
            ->and($result->link('medium'))->toBe("https://cdn.tinypeexi.test/m/acme/{$sha}/w800.webp?asset_id={$id}")
            ->and($result->link('thumbnail'))->toBe((string) documan()->show($sha)->withAssetId($id)->thumbnail())
            ->and($result->link('small'))->toBeNull()
            ->and(array_keys($result['links']))->toBe(['original', 'medium', 'thumbnail'])
            ->and($result->meta)->not->toHaveKey('links');
    });

    it('shows the upload the asset id names', function () {
        $sha = str_repeat('a', 64);
        $shown = documan()->show($sha)->withAssetId('asset-1');

        expect((string) $shown->medium())->toBe("https://cdn.tinypeexi.test/m/acme/{$sha}/w800.webp?asset_id=asset-1")
            ->and((string) $shown->original())->toBe("https://cdn.tinypeexi.test/m/acme/{$sha}/original?asset_id=asset-1");
    });

    it('shows each size, and the original as uploaded', function () {
        $sha = str_repeat('a', 64);

        expect((string) documan()->show($sha)->medium())->toBe("https://cdn.tinypeexi.test/m/acme/{$sha}/w800.webp")
            ->and((string) documan()->show($sha)->original())->toBe("https://cdn.tinypeexi.test/m/acme/{$sha}/original");
    });
});
