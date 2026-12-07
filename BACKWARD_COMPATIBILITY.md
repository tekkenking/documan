# TinyPeexi references on the existing Laravel 11 integration

This branch backports reference support to `db4059e`, the Documan revision locked by SimpooBusiness. Existing upload methods, legacy cast options, base_name/hash values, local filenames and stored URLs remain supported. No database migration is performed by this package.

The TinyPeexi adapter adds `asset_id`, `tenant`, `status`, `provider` and delivery `links` to upload receipts. `base_name` remains the SHA. A `queued` receipt is successful: its original already exists; a thumbnail URL uses TinyPeexi's fallback until ready. These are additive package receipt fields, not a requirement to store the entire response.

Applications can opt into separate nullable metadata columns per file:

```php
'image' => DocumanCast::class . ':gallery_photos:small:image_asset_id:image_provider:image_tenant'
```

Pass the server-generated upload receipt into the cast, instead of discarding it and assigning only `base_name`:

```php
$product->image = $receipt;
$product->save();
$url = $product->image->small;
$sourceForPdf = $product->image->localPath('small');
```

Migrate the metadata columns before enabling these cast options. Hide and guard the new columns from existing public responses and request mass assignment. UploadedFile assignments also retain metadata. Unchanged raw names retain their saved reference; replacing or clearing a name clears stale metadata. Casts without metadata options continue storing only the original filename/hash.

Saved provider/tenant metadata controls reads independently of the current user's upload preference. For opted-in legacy records with no metadata, a 64-character hexadecimal value is read as a TinyPeexi hash; other filenames use their filesystem disk; stored HTTP URLs remain literal. This classification does not infer an asset ID or authorize remote deletion. A local disk may itself be S3-backed: `local` means the configured Documan filesystem, not necessarily this server's hard drive.

For explicit usage outside a cast:

```php
$file = documan('gallery_photos')->show($sha)
    ->withStorageProvider('tinypeexi', $tenant)->withAssetId($assetId);
$url = $file->small;
$file->deleteReference();
```

`deleteReference()` requires a verified ownership reference and propagates provider failures, including 409. It never guesses an ID. The legacy `delete($name)` remains a filesystem operation; do not use it to unlink TinyPeexi uploads. Logical record deletion and durable retry of remote unlinking must be coordinated in the application, outside request-time provider calls. TinyPeexi retains physical bytes while other references exist; after the last reference, its configurable default retention is seven days.

The old two-argument `ShowAdapter::externalShow()` and one-argument `UploadAdapter::forDocuman()` signatures remain overridable. Reference-aware custom adapters implement `externalShowReference()`; selected reads fail explicitly if an adapter cannot preserve the selector. SHA-only use with the old SDK remains supported. Use the SDK compatibility backport for reference-aware calls.

Tests use fake HTTP and filesystem disks. They cover queued receipts, original/thumbnail URLs, metadata persistence, profile changes, legacy values, selected deletion, missing-ID refusal and old adapter signatures. No production calls, migrations or data copies are involved.
