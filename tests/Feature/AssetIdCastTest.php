<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Tekkenking\Documan\DocumanCast;
use Tekkenking\Documan\Interface\ExternalShow;
use Tekkenking\Documan\Interface\ExternalUpload;

/*
|--------------------------------------------------------------------------
| The asset id: kept in a second column by the cast, passed to the adapter
|--------------------------------------------------------------------------
*/

class ReferenceUploadAdapter implements ExternalUpload
{
    public function externalUpload(UploadedFile|array $file, array $sizes = []): array|bool
    {
        return ['base_name' => 'sha-'.$file->getClientOriginalName(), 'asset_id' => 'asset-'.$file->getClientOriginalName(), 'provider' => 'test'];
    }

    public function forDocuman(array $assets): string|array
    {
        return $assets;
    }
}

class ReferenceShowAdapter implements ExternalShow
{
    public function externalShow(string $fileSha, int|string|null $size = null, ?string $assetId = null): string
    {
        return "https://media.test/{$fileSha}/{$size}".($assetId !== null ? "?asset_id={$assetId}" : '');
    }

    public function resolveSize(int|string|null $size): int
    {
        return 0;
    }
}

/** An adapter written before asset ids, with the interface's two parameters. */
class OlderShowAdapter implements ExternalShow
{
    public function externalShow(string $fileSha, int|string|null $size = null): string
    {
        return "https://old.test/{$fileSha}/{$size}";
    }

    public function resolveSize(int|string|null $size): int
    {
        return 0;
    }
}

beforeEach(function () {
    $config = require __DIR__.'/../../config/documan.php';
    $config['externalAdapter'] = ['enabled' => true, 'adapter' => ['upload' => ReferenceUploadAdapter::class, 'show' => ReferenceShowAdapter::class]];
    config()->set('documan', $config);
});

function productWithAssetColumn(): Model
{
    return new class extends Model {
        protected $guarded = [];

        protected $casts = ['image' => DocumanCast::class.':public:medium:image_asset_id'];
    };
}

it('passes the asset id to the show adapter', function () {
    expect((string) documan()->show('sha-1')->withAssetId('asset-1')->medium())->toBe('https://media.test/sha-1/medium?asset_id=asset-1')
        ->and((string) documan()->show('sha-1')->medium())->toBe('https://media.test/sha-1/medium')
        ->and(documan()->show('sha-1')->withAssetId('asset-1')->assetId())->toBe('asset-1');
});

it('leaves an older adapter, without the parameter, working', function () {
    config()->set('documan.externalAdapter.adapter.show', OlderShowAdapter::class);

    expect((string) documan()->show('sha-1')->withAssetId('asset-1')->medium())->toBe('https://old.test/sha-1/medium');
});

it('fills both columns on upload, and shows with the asset id', function () {
    $product = productWithAssetColumn();
    $product->image = UploadedFile::fake()->image('a.jpg', 10, 10);

    //Read back as the next request would load it.
    $loaded = productWithAssetColumn()->setRawAttributes($product->getAttributes());

    expect($product->getAttributes())->toBe(['image' => 'sha-a.jpg', 'image_asset_id' => 'asset-a.jpg'])
        ->and((string) $loaded->image->medium())->toBe('https://media.test/sha-a.jpg/medium?asset_id=asset-a.jpg')
        ->and($loaded->image->assetId())->toBe('asset-a.jpg');
});

it('keeps the asset id when the same file is set again, and clears it for another', function () {
    $product = productWithAssetColumn();
    $product->setRawAttributes(['image' => 'sha-a.jpg', 'image_asset_id' => 'asset-a.jpg']);

    $product->image = $product->image;
    expect($product->getAttributes()['image_asset_id'])->toBe('asset-a.jpg');

    $product->image = 'sha-a.jpg';
    expect($product->getAttributes()['image_asset_id'])->toBe('asset-a.jpg');

    $product->image = 'sha-b.jpg';
    expect($product->getAttributes())->toBe(['image' => 'sha-b.jpg', 'image_asset_id' => null]);
});

it('leaves a cast without the column as it was', function () {
    $product = new class extends Model {
        protected $guarded = [];

        protected $casts = ['image' => DocumanCast::class.':public:medium'];
    };
    $product->image = UploadedFile::fake()->image('a.jpg', 10, 10);
    $loaded = (clone $product)->setRawAttributes($product->getAttributes());

    expect($product->getAttributes())->toBe(['image' => 'sha-a.jpg'])
        ->and($loaded->image->assetId())->toBeNull();
});
