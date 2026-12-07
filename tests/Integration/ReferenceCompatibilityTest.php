<?php

namespace Tekkenking\Documan\Tests\Integration;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tekkenking\Documan\Documan;
use Tekkenking\Documan\DocumanCast;
use Tekkenking\Documan\DocumanException;
use Tekkenking\Documan\ExternalProviders\TinyPeexi\ShowAdapter;
use Tekkenking\Documan\ExternalProviders\TinyPeexi\UploadAdapter;
use Tekkenking\Documan\Tests\TestCase;

// Exact legacy override signatures must continue loading.
class LegacyShow extends ShowAdapter
{
    public function externalShow(string $fileSha, int|string|null $size = null): string { return 'legacy'; }
}
class LegacyUpload extends UploadAdapter
{
    public function forDocuman(array $assets): string|array { return ['base_name' => 'legacy']; }
}

class ReferenceCompatibilityTest extends TestCase
{
    private const SHA = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const ID = '11111111-2222-4333-8444-555555555555';

    protected function setUp(): void
    {
        parent::setUp();
        if (!class_exists(\Tekkenking\TinyPeexi\TinyPeexiServiceProvider::class)) {
            $this->markTestSkipped('Set TINYPEEXI_SRC to the compatible SDK checkout.');
        }
        app()->register(\Tekkenking\TinyPeexi\TinyPeexiServiceProvider::class);
        config()->set('tinypeexi.api_url', 'https://api.tinypeexi.test');
        config()->set('tinypeexi.delivery_url', 'https://cdn.tinypeexi.test');
        config()->set('tinypeexi.tenant_slug', 'configured-tenant');
        config()->set('tinypeexi.advanced.retries', 0);
        config()->set('documan.disk', 'testing');
        config()->set('documan.externalAdapter.enabled', true);
        config()->set('filesystems.disks.testing', ['driver' => 'local', 'root' => storage_path('framework/testing/documan'), 'url' => 'https://local.test/images']);
        Storage::fake('testing');
        config()->set('filesystems.disks.testing.root', rtrim(Storage::disk('testing')->path(''), '/'));
        Http::preventStrayRequests();
    }

    private function model(): Model
    {
        return new class extends Model {
            protected $guarded = [];
            protected $casts = ['image' => DocumanCast::class.':testing:small:image_asset_id:image_provider:image_tenant'];
        };
    }

    private function receipt(): array
    {
        return ['base_name' => self::SHA, 'asset_id' => self::ID, 'tenant' => 'saved-tenant', 'status' => 'queued', 'provider' => 'tinypeexi'];
    }

    public function test_a_queued_upload_keeps_its_reference_and_immediate_urls(): void
    {
        Http::fake(['api.tinypeexi.test/v1/assets' => Http::response([[
            'id' => self::ID, 'tenant' => 'saved-tenant', 'sha256' => self::SHA,
            'status' => 'queued', 'orig_key' => 'opaque/internal/key',
        ]])]);
        $receipt = documan('testing')->small()->upload_without_request(UploadedFile::fake()->image('photo.jpg'));
        $this->assertSame(self::SHA, $receipt['base_name']);
        $this->assertSame(self::ID, $receipt['asset_id']);
        $this->assertSame('queued', $receipt['status']);
        $base = 'https://cdn.tinypeexi.test/m/saved-tenant/'.self::SHA;
        $this->assertSame($base.'/original?asset_id='.self::ID, $receipt['links']['original']);
        $this->assertSame($base.'/w170.webp?asset_id='.self::ID, $receipt['links']['small']);
        Http::assertSentCount(1); // URL construction performs no provider reads.
    }

    public function test_metadata_is_opt_in_and_old_hash_values_are_unchanged(): void
    {
        $old = new class extends Model {
            protected $guarded = [];
            protected $casts = ['image' => DocumanCast::class.':testing:small'];
        };
        $old->image = $this->receipt();
        $this->assertSame(['image' => self::SHA], $old->getAttributes());
        $new = $this->model();
        $new->image = $this->receipt();
        $this->assertSame(['image' => self::SHA, 'image_asset_id' => self::ID, 'image_provider' => 'tinypeexi', 'image_tenant' => 'saved-tenant'], $new->getAttributes());
    }

    public function test_saved_cloud_image_ignores_a_later_local_upload_preference(): void
    {
        $new = $this->model();
        $new->image = $this->receipt();
        config()->set('documan.externalAdapter.enabled', false);
        $loaded = $this->model()->setRawAttributes($new->getAttributes());
        $url = 'https://cdn.tinypeexi.test/m/saved-tenant/'.self::SHA.'/w170.webp?asset_id='.self::ID;
        $this->assertSame($url, $loaded->image->localPath('small'));
        $this->assertSame($url, $loaded->image->small);
        Http::assertNothingSent();
    }

    public function test_legacy_local_files_and_urls_survive_enabling_cloud_uploads(): void
    {
        Storage::disk('testing')->put('old.jpg', 'original');
        $local = $this->model()->setRawAttributes(['image' => 'old.jpg']);
        $this->assertSame(Storage::disk('testing')->path('old.jpg'), $local->image->localPath('small'));
        $plain = $this->model()->setRawAttributes(['image' => 'https://old.test/photo.jpg']);
        $this->assertSame('https://old.test/photo.jpg', $plain->image->small);
        $hash = $this->model()->setRawAttributes(['image' => self::SHA]);
        $this->assertStringNotContainsString('asset_id', $hash->image->small);
        Http::assertNothingSent();
    }

    public function test_same_hash_keeps_reference_but_raw_replacement_clears_it(): void
    {
        $model = $this->model();
        $model->image = $this->receipt();
        $model->image = self::SHA;
        $this->assertSame(self::ID, $model->getAttributes()['image_asset_id']);
        $model->image = 'local.jpg';
        $this->assertNull($model->getAttributes()['image_asset_id']);
        $this->assertSame('local', $model->getAttributes()['image_provider']);
        $this->assertNull($model->getAttributes()['image_tenant']);
    }

    public function test_reference_delete_never_drops_the_selector_or_deletes_local_files(): void
    {
        Http::fake(['*' => Http::response('', 204)]);
        $model = $this->model();
        $model->image = $this->receipt();
        $this->assertTrue($model->image->deleteReference());
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && $r->url() === 'https://api.tinypeexi.test/v1/assets/'.self::SHA.'?asset_id='.self::ID);
    }

    public function test_a_legacy_hash_cannot_guess_an_ownership_reference_to_delete(): void
    {
        $model = $this->model()->setRawAttributes(['image' => self::SHA]);
        $this->expectException(DocumanException::class);
        try { $model->image->deleteReference(); } finally { Http::assertNothingSent(); }
    }

    public function test_old_adapter_subclass_signatures_still_load(): void
    {
        $this->assertSame('legacy', (new LegacyShow)->externalShow('sha', 'small'));
        $this->assertSame(['base_name' => 'legacy'], (new LegacyUpload)->forDocuman([]));
    }
    public function test_repeated_size_properties_keep_their_own_urls(): void
    {
        $model = $this->model();
        $model->image = $this->receipt();
        $file = $model->image;
        $base = 'https://cdn.tinypeexi.test/m/saved-tenant/'.self::SHA;
        $this->assertSame($base.'/original?asset_id='.self::ID, $file->original);
        $this->assertSame($base.'/w170.webp?asset_id='.self::ID, $file->small);
        $this->assertSame($base.'/w800.webp?asset_id='.self::ID, $file->medium);
        Http::assertNothingSent();
    }
}
