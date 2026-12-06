# Documan — Laravel File Upload & Display Manager

[![Latest Version on Packagist](https://img.shields.io/packagist/v/tekkenking/documan.svg?style=flat-square)](https://packagist.org/packages/tekkenking/documan)
[![Total Downloads](https://img.shields.io/packagist/dt/tekkenking/documan.svg?style=flat-square)](https://packagist.org/packages/tekkenking/documan)
[![PHP Version](https://img.shields.io/packagist/php-v/tekkenking/documan.svg?style=flat-square)](https://packagist.org/packages/tekkenking/documan)
[![License](https://img.shields.io/packagist/l/tekkenking/documan.svg?style=flat-square)](LICENSE)
[![Tests](https://github.com/tekkenking/documan/actions/workflows/tests.yml/badge.svg)](https://github.com/tekkenking/documan/actions/workflows/tests.yml)

Upload a file once and get back every size you need. Documan stores the original on any Laravel filesystem disk and automatically creates named image variants you can fetch by name — like Cloudinary, but fully self-hosted on a disk you control.

```php
// Upload an avatar and generate three sizes
$result = documan('s3')->small()->thumbnail()->medium()->upload($request, 'avatar');

$user->avatar = $result['base_name'];
$user->save();

// Fetch any size back
documan('s3')->show($user->avatar)->medium();
```

Or let an Eloquent cast handle all of it:

```php
protected $casts = [
    'avatar' => DocumanCast::class.':s3:small|thumbnail|medium',
];

$user->avatar = 'avatar';   // the file input name
$user->save();              // uploads and resizes here

echo $user->avatar->medium();
```

## Features

- **Any disk** — local, S3, or any S3-compatible driver, using the disks already in your `filesystems.php`. [Tested on real S3 storage](#test-status).
- **Named image variants** — five built-in sizes plus any custom size you define
- **Eloquent cast** — upload on save, resolve URLs on read
- **Validation rule** — `DocumanFile` covers images, PDFs, documents, spreadsheets and presentations
- **Soft deletes** — move files to a trash folder instead of destroying them
- **CDN support** — build display URLs against a remote host
- **Queue support** — generate variants in background jobs
- **WebP and AVIF output** — optional `.webp` and `.avif` copies of every variant, for smaller files
- **Resource limits** — file size, upload total, file count and pixel limits enforced by default
- **Photo privacy** — the GPS position and other hidden data are removed from images before they are stored, without re-encoding them
- **Duplicate detection** — every image gets a fingerprint, so the same picture uploaded twice can be refused, with no AI
- **AI features** (optional, Claude, GPT, or any provider through the Laravel AI SDK):
  - **Alt text** — a description and tags for every image
  - **Checks** — refuse the wrong file before it is stored: `verifyIf('a driver licence')`, `moderate()`, `readable()`, `find('Temitayo')`, `notExpired()`, also as a validation rule
  - **Reading** — `extract(['name', 'expiry date'])` off images and PDFs, and your own questions with `ask()`
  - **Shaping** — smart crop around the subject, readable file names, and copies with private details blacked out
  - **No waiting** — run it all on your queue with `inBackground()`
  - **Measured** — 99.4% of 346 checks right on [a 50-image benchmark](docs/benchmark.md), for $0.65 per 1,000 images with Claude Haiku
- **Works with Spatie Media Library** — check, describe, read, crop around the subject and black out files that Media Library stores, with `Documan::analyze($file)`
- **A skill for AI coding assistants** — teaches Claude Code, Cursor and others to use documan correctly; offered by Laravel Boost

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [AI Coding Assistants](#ai-coding-assistants)
- [Basic Usage](#basic-usage)
- [Displaying / Showing a File](#displaying--showing-a-file)
- [Deleting a File](#deleting-a-file)
- [Available Default Sizes](#available-default-sizes)
- [Validation Rule](#validation-rule)
- [Using the Cast](#using-the-cast)
- [Serving Through a CDN](#serving-through-a-cdn)
- [Return Format](#return-format)
- [S3 / Cloud File Visibility](#s3--cloud-file-visibility)
- [Storing on S3 and S3-Compatible Disks](#storing-on-s3-and-s3-compatible-disks)
- [Async / Queue Processing](#async--queue-processing)
- [Hidden Photo Data](#hidden-photo-data)
- [Spotting Duplicate Images](#spotting-duplicate-images)
- [AI Features](#ai-features)
  - [Setting up in 3 steps](#setting-up-in-3-steps)
  - [Reading the answers](#reading-the-answers)
  - [Describing images](#describing-images)
  - [Checking uploads](#checking-uploads)
  - [Reading text, and PDFs](#reading-text-and-pdfs)
  - [Smart crop](#smart-crop)
  - [Readable file names](#readable-file-names)
  - [Your own questions](#your-own-questions)
  - [Blacking out private details](#blacking-out-private-details)
  - [Running in the background](#running-in-the-background)
  - [Connections and models](#connections-and-models)
  - [Cost and speed](#cost-and-speed)
  - [How accurate is it?](docs/benchmark.md)
  - [Testing](#testing)
- [Using documan with Spatie Media Library](#using-documan-with-spatie-media-library)
- [External Adapter](#external-adapter)
- [Global Helper Functions](#global-helper-functions)
- [Full Configuration Reference](#full-configuration-reference)
- [Upgrading to 1.0](#upgrading-to-10)
- [Migration from Earlier Versions](#migration-from-earlier-versions)
- [Test Status](#test-status)
- [License](#license)

## Requirements

- PHP ^8.2
- Laravel 12.x or 13.x
- `ext-fileinfo`, and for image variants either `ext-imagick` (preferred) or `ext-gd`. With GD, `ext-exif` is needed to turn phone photos the right way up.

## Installation

```bash
composer require tekkenking/documan
```

Laravel discovers the package on its own. There is no provider to register.

## Configuration

Publish the config file:

```bash
php artisan vendor:publish --provider="Tekkenking\Documan\DocumanServiceProvider"
```

This creates `config/documan.php`. See the [Full Configuration Reference](#full-configuration-reference) section for every available key.

---

## AI Coding Assistants

documan ships an [Agent Skill](resources/boost/skills/handling-uploads-with-documan/SKILL.md) that teaches coding assistants such as Claude Code, Cursor and Codex to use it correctly: storing `base_name` rather than URLs, checks that refuse files when the AI is down, keeping refusing checks out of the background, and faking the AI in tests.

With [Laravel Boost](https://laravel.com/docs/boost), run `php artisan boost:install`, or `php artisan boost:update` if Boost is already set up, and tick **tekkenking/documan** when it asks which third-party skills to add. Boost copies the skill to every assistant you chose. Run it in your own terminal: from a Composer script it runs without questions and doesn't offer new packages.

Without Boost, copy the folder into your assistant's skills folder, for example for Claude Code:

```bash
cp -R vendor/tekkenking/documan/resources/boost/skills/handling-uploads-with-documan .claude/skills/
```

---

## Basic Usage

### Uploading a File

The original file is **always** stored automatically — it is saved as the plain `base_name` on disk (no prefix). Resized variants are stored alongside it with their size prefix (e.g. `medium_AbCdEfGhIj.jpg`).

```php
use Illuminate\Http\Request;

public function store(Request $request)
{
    $result = documan('my_disk')
        ->small()
        ->thumbnail()
        ->medium()
        ->upload($request, 'avatar');

    // Save base_name to the database
    $user->avatar = $result['base_name'];
    $user->save();
}
```

#### What `upload()` gives back

`$result` is an array describing what was stored. Nothing here needs configuring; it is what the call returns:

```php
[
    'fileType'   => 'image',
    'base_name'  => 'AbCdEfGhIj.jpg',            // the original on disk; store this
    'variations' => [
        'original'  => 'AbCdEfGhIj.jpg',
        'small'     => 'small_AbCdEfGhIj.jpg',
        'thumbnail' => 'thumbnail_AbCdEfGhIj.jpg',
        'medium'    => 'medium_AbCdEfGhIj.jpg',
    ],
    'links' => [                                 // one URL per variation
        'original'  => 'https://example.com/storage/my_disk/AbCdEfGhIj.jpg',
        'small'     => 'https://example.com/storage/my_disk/small_AbCdEfGhIj.jpg',
        'thumbnail' => 'https://example.com/storage/my_disk/thumbnail_AbCdEfGhIj.jpg',
        'medium'    => 'https://example.com/storage/my_disk/medium_AbCdEfGhIj.jpg',
    ],
    'fingerprint' => 'c3e1f0a8b4d29e07',         // images only; see "Spotting Duplicate Images"
]
```

`links` is there by default; see [Return Format](#return-format) to turn it off or to add local paths.

> **Backward compatibility** — Images uploaded with an earlier version of Documan may have their original stored as `original_AbCdEfGhIj.jpg` (with the `original_` prefix). Documan handles both formats transparently when displaying and deleting files.

### Uploading Without a Request Object

If you already have a file object (e.g. from a test or a queued job), use `upload_without_request()`:

```php
$result = documan('my_disk')
    ->small()
    ->medium()
    ->upload_without_request($uploadedFileObject);
```

### Moving a File Between Disks

`move()` copies a file from a source disk to the currently configured disk and creates the requested size variants:

```php
$result = documan('destination_disk')
    ->thumbnail()
    ->medium()
    ->move('AbCdEfGhIj.jpg', 'source_disk');
```

The source is copied through a temporary file using streams, and upload size limits are applied during the copy. Pass a plain storage filename, not a path: file names containing `/`, `\`, control characters, `.` or `..` are rejected. The same filename rule applies to `delete()` and custom size names. `move()` also recognizes legacy originals stored with an `original_` prefix.

### Uploading with Custom Sizes

Pass an associative array of `name => ['width' => x, 'height' => y]` to register arbitrary sizes at upload time:

```php
$result = documan('my_disk')
    ->sizes([
        'large' => ['width' => 1200, 'height' => 900],
        'icon'  => ['width' => 32,   'height' => 32],
    ])
    ->upload($request, 'photo');
```

You can also reference an existing default size by its string name in the array:

```php
->sizes(['medium', 'thumbnail'])
```

### Upload and image limits

The defaults limit each file to 20 MiB, the total upload to 40 MiB, and each upload call to 20 files. Image size requests are limited by `maxVariantsPerUpload` (20 by default). Set any of these limits to `0` to disable it. Configure these values in the published `config/documan.php`.

`maxImagePixels` defaults to 40 million pixels and is checked when image resizing runs, including source and output dimensions. An original-only image upload does not invoke resizing. To save WebP or AVIF copies of each resized image, see [WebP and AVIF copies](#webp-and-avif-copies).

### WebP and AVIF copies

Both are off by default. Turn either on in `config/documan.php`, and every resized size gets a copy next to it in that format:

```php
'outputWebp' => true,   // medium_photo.jpg → also medium_photo.webp
'outputAvif' => true,   // medium_photo.jpg → also medium_photo.avif
'avifQuality' => 70,    // AVIF's own quality, 1–100
```

The original upload is never copied, only the resized sizes. `delete()` and a failed upload remove the copies too.

What they cost and save, from 1200-pixel photos on Imagick:

| Format | Size | Looks like the JPEG? | Time to make |
|---|---|---|---|
| JPEG at 90 (`imageQuality`) | 305 KB | — | 0.06 s |
| WebP at 90 | 259 KB (15% smaller) | yes | 0.3 s |
| AVIF at 70 (`avifQuality`) | 163 KB (47% smaller) | almost (similarity 0.986 against 0.990) | 0.7 s |

AVIF has its own quality setting because at the JPEG's number it comes out as big as the JPEG. At 70 it matches a JPEG at 90 for about half the size. Lower is smaller and softer.

The copies are off by default because each one is an extra file to store for every size, and AVIF makes each upload slower. Turn them on when your pages link to them. With [`queue.enabled`](#async--queue-processing), the copies are made in the background with the sizes.

AVIF needs Imagick or GD built with AVIF support. Without it, documan stores the other files, skips the `.avif` copy and logs a warning. Check with:

```bash
php -r 'var_dump(extension_loaded("imagick") ? Imagick::queryFormats("AVIF") : (bool) (imagetypes() & IMG_AVIF));'
```

documan saves the copies; your page chooses which one each browser gets. With public files:

```blade
@php($jpg = documan('public')->show($photo)->medium)
<picture>
    <source srcset="{{ preg_replace('/\.\w+$/', '.avif', $jpg) }}" type="image/avif">
    <source srcset="{{ preg_replace('/\.\w+$/', '.webp', $jpg) }}" type="image/webp">
    <img src="{{ $jpg }}" alt="">
</picture>
```

The browser takes the first format it can show, and falls back to the JPEG.

### Adding Extra Allowed Extensions

```php
$result = documan('my_disk')
    ->addExtension(['zip', 'txt'])
    ->upload($request, 'file');

// $result['fileType'] => 'others'
```

Note the two spellings: `upload()` reports an added type as `others`, while `getType()` on a shown file reports `other`.

The built-in types are recognised by their contents. A type you add this way is not one Documan can recognise, so it is matched on the file's **extension**, which the uploader controls. Add only types you are happy to store from that user, and do not serve them from a path that executes code. Extensions a web server may run (`php`, `phtml`, `phar` and similar) are refused even if you add them.

### How a file is named

The stored extension follows the file's contents, not the name it was sent with: a PNG uploaded as `photo.jpg` is stored as `.png`.

### When an upload fails

If any file in an upload call is refused or cannot be processed, everything that call had already stored is removed before the exception is thrown, so a failed upload leaves nothing behind.

---

## Displaying / Showing a File

Use `show($baseName)` to set the file, then name a size. As a **property** it gives the URL as a string; as a **method** it gives an object that prints as the URL, so both work in a Blade template:

```php
$doc = documan('my_disk')->show($user->avatar);

$url = $doc->medium;            // string
echo $doc->medium();            // prints the URL
$url = $doc->medium()->first(); // string
```

```php
// Named sizes
$url = documan('my_disk')->show($user->avatar)->medium();
$url = documan('my_disk')->show($user->avatar)->thumbnail();
$url = documan('my_disk')->show($user->avatar)->small();
$url = documan('my_disk')->show($user->avatar)->big();
$url = documan('my_disk')->show($user->avatar)->tiny();

// Original (full-size)
$url = documan('my_disk')->show($user->avatar)->original();

// Custom size (resolves to a variant named 'custom', or any name you supply)
$url = documan('my_disk')->show($user->avatar)->custom('large');

// Return only the filename instead of the full URL
$name = documan('my_disk')->show($user->avatar, true)->medium();
```

If the size asked for was never created, the original is returned instead.

On a remote disk such as S3, that fallback costs one request to the storage provider for every image shown. For a page listing many images, set `'verifyVariantExists' => false` in `config/documan.php`: the check is skipped and the name is trusted, so a size that was never created gives a broken link rather than the original.

### Show Helper Methods

After calling `show()`, the following helper methods are also available:

| Method | Returns | Description |
|---|---|---|
| `getExtension()` | `string` | File extension derived from the stored `base_name` |
| `getType()` | `string` | Group name, worked out from the extension: `image`, `pdf`, `document`, `excel`, `powerpoint`, or `other` for anything else |
| `mimeType()` | `string` | MIME type string (e.g. `image/jpeg`) |
| `localPath(string $size)` | `string` | Absolute local filesystem path to the given size variant |
| `showFileName()` | `?string` | The raw `base_name` that was passed to `show()` |

```php
$doc = documan('my_disk')->show($user->avatar);

$ext  = $doc->getExtension();   // 'jpg'
$type = $doc->getType();        // 'image'
$mime = $doc->mimeType();       // 'image/jpeg'
$path = $doc->localPath('medium'); // '/var/www/storage/app/my_disk/medium_AbCdEfGhIj.jpg'
```

---

## Deleting a File

`delete()` removes the original **and** all resized variants. It respects the `delete.mode` setting in `config/documan.php`:

- **`hard`** *(default)* — files are permanently removed from disk.
- **`soft`** — files are moved to a configurable trash folder on the same disk, allowing recovery before a final hard purge.

```php
// Hard delete (permanent) — uses the config default
documan('my_disk')->delete($user->avatar);

// Soft delete — override mode at runtime
config(['documan.delete.mode' => 'soft']);
documan('my_disk')->delete($user->avatar);
// Files are moved to: {disk_root}/trash/{filename}

// Delete multiple files at once
documan('my_disk')->delete([$user->avatar, $user->cover_photo]);
```

Both the current (un-prefixed) and the legacy (`original_`-prefixed) originals are handled automatically, along with the `.webp` copies made when `outputWebp` is on and the `custom` size.
If an upload used runtime-defined sizes under other names, include those names so their variants are deleted too:

```php
documan('my_disk')->delete($user->avatar, ['large', 'icon']);
```

---

## Available Default Sizes

| Size      | Width | Height | Method      |
|-----------|-------|--------|-------------|
| big       | 1600  | 1600   | `->big()`   |
| medium    | 800   | 800    | `->medium()`|
| thumbnail | 400   | 400    | `->thumbnail()` |
| small     | 170   | 170    | `->small()` |
| tiny      | 50    | 50     | `->tiny()`  |

All sizes can be overridden in `config/documan.php` under `defaultImageSizes`, or per-call by passing a `['width' => x, 'height' => y]` array to the named method:

```php
->medium(['width' => 600, 'height' => 400])
```

A size is a box the image is fitted **inside**. The picture keeps its shape and is never enlarged: a 1600×900 photo asked for at `medium` (800×800) is stored at 800×450, and a 300×200 image stays 300×200. Photos carrying a rotation note from a phone camera are turned upright first.

To **fill** the box instead, cutting off what doesn't fit, add `'crop' => true`: `->medium(['width' => 400, 'height' => 400, 'crop' => true])`. With AI on, the crop is cut around the picture's subject; see [Smart crop](#smart-crop).

For a fully ad-hoc size, use `custom()`:

```php
// Upload mode: adds a 'custom' size variant
->custom(280, 400)

// Show mode: retrieves the variant named 'large'
->custom('large')
```

---

## Validation Rule

Use the `DocumanFile` rule to validate uploaded files against Documan's supported MIME groups before uploading:

```php
use Tekkenking\Documan\Rules\DocumanFile;

// Allow any Documan-supported type
'file'   => ['required', new DocumanFile()],

// Restrict to a single group
'avatar' => ['required', new DocumanFile('image')],

// Restrict to multiple groups
'report' => ['required', new DocumanFile(['pdf', 'document'])],
```

Supported groups: `image`, `excel`, `document`, `powerpoint`, `pdf`.

To check what an image or PDF shows, such as "is this a driver licence", use `Documan::rule()`: see [As a validation rule](#as-a-validation-rule).

---

## Using the Cast

Cast an Eloquent column to `DocumanCast` to get automatic upload-on-save and URL-resolution-on-read:

```php
use Tekkenking\Documan\DocumanCast;

protected $casts = [
    // Basic — disk only
    'avatar' => DocumanCast::class.':my_disk',

    // With size variants
    'avatar' => DocumanCast::class.':my_disk:small|thumbnail|medium',

    // CDN host (resolves URLs against the configured remote host)
    'avatar' => DocumanCast::class.':remote_my_disk',
];
```

**Reading** — the attribute returns a `Documan` instance; chain a size method to get the URL:

```php
echo $user->avatar->medium();
echo $user->avatar->thumbnail();

{{ $user->avatar->small }}   {{-- the same, as a property --}}
```

In `toArray()` and `toJson()` the attribute is the stored file name, as it is in the database.

**Writing** — pass the HTML input name and Documan uploads automatically:

```php
$user->avatar = 'avatar'; // input name in the current request
$user->save();            // upload happens here; base_name is stored in the DB
```

---

## Serving Through a CDN

This is about the **URL** a file is shown at, not where it is stored. Use `remoteDisk()` to build display URLs against another host, such as a CDN in front of your storage. To store files on S3, see [Storing on S3 and S3-Compatible Disks](#storing-on-s3-and-s3-compatible-disks).

```php
// Set in config/documan.php:
// 'remote' => ['host_url' => 'https://cdn.example.com', 'disk' => 'my_disk'],

$url = documan()
    ->remoteDisk()              // uses host_url + disk from config
    ->show($user->avatar)
    ->medium();

// Override at runtime
$url = documan()
    ->remoteDisk('my_disk', 'https://cdn.example.com')
    ->show($user->avatar)
    ->medium();
```

---

## Return Format

### Links and Paths

By default, `upload()` includes a `links` key with full URLs for every variant. You can also request absolute local filesystem paths via the `paths` key. Both can be toggled in config or at runtime:

```php
// Fluent override
$result = documan('my_disk')
    ->returnWithLinks(true)
    ->returnWithPaths(true)
    ->medium()
    ->upload($request, 'photo');

// $result['links']['medium'] => 'https://...my_disk/medium_AbCdEfGhIj.jpg'
// $result['paths']['medium'] => '/var/www/storage/app/my_disk/medium_AbCdEfGhIj.jpg'
```

### Array vs Collection

By default `upload()` returns a plain PHP array. Set `defaultReturn` to `'Collection'` in `config/documan.php` to receive an object instead: a `DocumanSingle` for one file, a `DocumanCollections` for several.

---

## S3 / Cloud File Visibility

By default, files uploaded to cloud disks (such as S3) are stored as **public**, meaning they can be accessed directly via their URL. This is controlled by the `s3_visibility` config key.

### Config default

```php
// config/documan.php
's3_visibility' => 'public',   // 'public' | 'private'
```

Set it to `'private'` to make all uploads private by default (useful when you serve files via signed URLs or a CDN).

### Runtime override

Use the `->visibility()` method to change visibility for a single upload without touching the config:

```php
// Upload as private for this call only
$result = documan('my_disk')
    ->visibility('private')
    ->medium()
    ->upload($request, 'document');

// Upload as public (explicit, even if config is set to private)
$result = documan('my_disk')
    ->visibility('public')
    ->upload($request, 'avatar');
```

The `->visibility()` call is chainable and can be placed anywhere before `->upload()`.

> **Note:** Visibility is passed as an option to every `Storage::disk()->put()` call, including resized variants and WebP copies. For local disks the option is silently ignored by Laravel, so it is safe to set it globally even in mixed-disk setups.

---

## Storing on S3 and S3-Compatible Disks

Documan fully supports S3-compatible remote disks. Image resizing, uploads, and display URLs all work the same way as with a local disk — you only need to point `disk` at a disk configured with the `s3` driver.

Documan does not define or control disk configuration itself — it simply uses whatever disk you've configured in your app's `config/filesystems.php`, exactly as Laravel resolves it via `Storage::disk()`. Configure your `s3` disk following [Laravel's own filesystem documentation](https://laravel.com/docs/filesystem#s3-driver-configuration), then reference it by name:

```php
$result = documan('s3')
    ->medium()
    ->small()
    ->upload($request, 'avatar');
```

### How image resize behaves with a remote disk

- The uploaded file itself is always read from PHP's local temp upload location — no change there.
- The **original** and every resized **variant** are written straight to the remote disk via `Storage::disk($disk)->put(...)`, the same code path used for local disks.
- If Documan ever needs to re-read an *already stored* remote object for processing (for example when resizing from a stored file name rather than a fresh upload), the object is streamed from the disk into a secure local temp file (`tempnam()`), processed, and the temp file is deleted immediately afterwards in a `finally` block — it is never left behind.
- Nothing assumes a local `root` path exists for the disk; disk config without a `root` key (as is the case for `s3`) works out of the box.

### Public vs private objects and URL retrieval

- For **public** objects (`s3_visibility` / `->visibility('public')`), display URLs are generated with `Storage::disk($disk)->url($path)`, which returns the disk's configured public URL — `Storage::path()` is never used for remote disks since it has no meaning there.
- For **private** objects, `show()` returns a signed temporary URL from `Storage::disk($disk)->temporaryUrl()`. It lasts `s3_url_expiry` minutes (1440, one day, by default). If the driver cannot sign a URL, a warning is logged and the plain URL is returned. Visibility is read from `s3_visibility`, or from `->visibility('private')` on the same call: `documan('s3')->visibility('private')->show($file)->medium()`.
- The `links` that `upload()` returns for a private file are signed the same way, so they work straight away and stop working when they expire. Store `base_name`, not a link, and call `show()` when you need a fresh URL.
- `show()`/`localPath()` and the `paths` key in `upload()`'s return value are local-disk concepts. On a remote disk, `localPath()` (the read-side helper) falls back to the disk URL instead of a filesystem path, while the upload-side `paths` key stays `null` (there is no local root to report) — use the `links` key for the public URL instead.

---

## Async / Queue Processing

Set `queue.enabled = true` in `config/documan.php` to dispatch each resized variant as a background job. The original is always stored synchronously first so the queue job has a source image to read from.

```php
'queue' => [
    'enabled'    => true,
    'connection' => null,   // null = default QUEUE_CONNECTION
    'name'       => null,   // null = default queue name
],
```

---

## Hidden Photo Data

Phone photos carry hidden data (EXIF and XMP), often including the **GPS position the photo was taken at**. Documan removes it before an image is stored, so a profile photo taken at home doesn't publish the home's location.

```php
// config/documan.php
'strip_metadata' => env('DOCUMAN_STRIP_METADATA', 'all'),
```

| Value | Removes | Keeps |
| --- | --- | --- |
| `'all'` (default) | GPS position, camera details, captions, comments, and all other hidden data | The orientation, so photos stay the right way up |
| `'location'` | The GPS position only | Camera details and the orientation |
| `false` | Nothing | Everything, as uploaded |

Override it for one upload:

```php
documan('photos')->stripMetadata('location')->upload($request, 'photo');
documan('archive')->keepMetadata()->upload($request, 'scan');
```

- **No loss of quality.** The pixels are never re-encoded: the hidden data is overwritten in place.
- **The original and every size** are made from the cleaned copy.
- **JPEG, PNG and WebP** are cleaned, including the extra images iPhones store inside a JPEG. GIFs are stored as they are.
- **When in doubt, more is removed.** If a photo's GPS section can't be read safely in `'location'` mode, everything but the orientation is removed instead.
- **Upgrading from 1.0?** A config file published before this setting existed removes the GPS position only (`'location'`). Add the key to choose another mode.

---

## Spotting Duplicate Images

Every image upload gets a **fingerprint**: 16 characters describing what the picture looks like. A copy that was resized or re-saved gets the same fingerprint, near enough. No AI is involved, and it costs nothing.

```php
$result = documan('receipts')->upload($request, 'receipt');

$result['fingerprint'];   // 'c3e1f0a8b4d29e07' — keep it with your record
```

To refuse an image you already have, pass the fingerprints you kept:

```php
$known = Receipt::where('user_id', $user->id)->pluck('fingerprint');

documan('receipts')->rejectDuplicateOf($known)->upload($request, 'receipt');
// refused with "This image has already been uploaded." before anything is stored
```

### Before the upload, in validation

To refuse a copy with the rest of your form errors, use the rule:

```php
$known = Receipt::where('user_id', $user->id)->pluck('fingerprint');

$request->validate([
    'receipt' => ['required', 'image', Documan::notDuplicateOf($known)],
]);
// "This image has already been uploaded."
```

A file that isn't an image passes this rule, so keep `image` or `DocumanFile('image')` with it.

With [AI checks](#as-a-validation-rule), chain it onto the same rule. The duplicate check runs first, so a copy is refused without paying for an AI request:

```php
'receipt' => ['required', Documan::rule()->notDuplicateOf($known)->verifyIf('a shop receipt')],
```

### The fingerprint on its own

To get the fingerprint of a file without storing it, for an upload, a path or a Media Library item:

```php
$fingerprint = Documan::fingerprint($request->file('receipt'));   // null when it isn't an image
```

Or compare two yourself:

```php
Documan::isDuplicate($a, $b);   // true or false
```

Good for the same receipt claimed twice, or the same listing photo posted again.

- **What it catches:** the same picture resized, re-compressed, converted (JPEG to PNG) or with its hidden data removed.
- **What it misses:** a cropped, rotated or edited copy, or a photo of a screen.
- **Plain images can look alike.** A picture that is mostly one flat colour has little to fingerprint, so two different plain images may match.
- Change how close counts as "the same" with `fingerprints.tolerance` (default 6 of 64), or turn fingerprints off with `fingerprints.enabled`.

---

## AI Features

Documan can ask an AI model about each image or PDF you upload. It is **off until you turn it on**, works with **Claude, GPT, or any provider the Laravel AI SDK supports**, and asks everything in **one request per file**, however many features you use.

**Storing files with another package?** Most features here also work on files documan doesn't store, such as Spatie Media Library's: see [Using documan with Spatie Media Library](#using-documan-with-spatie-media-library).

**How accurate is it?** We tested Claude Haiku, Claude Opus and GPT-6 Luna on 50 images: photos, receipts, signs, specimen ID cards, look-alikes, blurred copies and images with instructions printed on them. All three got over 97% of 346 checks right, and none accepted the wrong document or obeyed a printed instruction. Read the [benchmark](docs/benchmark.md), with every mistake shown.

| What you want | Method | What you read from `$result['ai']` |
| --- | --- | --- |
| Alt text, a description and tags | `describe()` (automatic) | `->describe->alt` |
| Refuse the wrong picture | `verifyIf('a driver licence')` | refused, or `->verify->passed` |
| Refuse unsuitable content | `moderate()` | refused, or `->moderate->safe` |
| Refuse blurry or unreadable photos | `readable()` | refused, or `->readable->passed` |
| Sort files into your categories | `classify(['receipt', 'invoice'])` | `->classify->label` |
| Read text off it | `extract(['name', 'expiry date'])` | `->extract['name']` |
| Check a name or number is on it | `find('Temitayo')` | refused, or `->find->passed` |
| Check a document is in date | `notExpired()` | refused, or `->expiry->passed` |
| Ask your own question | `ask('How many people?', 'number')` | `->ask['How many people?']` |
| Thumbnails that keep the subject | a size with `'crop' => true` (automatic) | `->focus` |
| Readable file names | `suggestName()` | `base_name` is `red-bicycle-a8f3k2.jpg` |
| A copy with private parts blacked out | `redact(['card number'])` | `->redact->file` |
| No waiting on the upload | `inBackground()` | a `FileAnalyzed` event |

### Setting up in 3 steps

**1. Turn it on and add a key** in `.env`. Use whichever provider you have a key for:

```ini
DOCUMAN_AI_ENABLED=true

DOCUMAN_AI=gpt              # or claude
OPENAI_API_KEY=sk-...       # from platform.openai.com
ANTHROPIC_API_KEY=sk-ant-... # from console.anthropic.com
```

**2. For Claude only,** install Anthropic's SDK. GPT needs nothing extra.

```bash
composer require anthropic-ai/sdk
```

**3. Upload as usual.** Every image now gets alt text:

```php
$result = documan('photos')->medium()->upload($request, 'photo');

$photo->alt = $result['ai']->describe->alt;   // 'A golden retriever catching a red frisbee on a beach'
```

That's it. Every other feature is one method away.

### Reading the answers

`$result['ai']` is an `AiResult` object. Each feature you asked for is a typed property, so your editor completes it and PHPStan checks it. Features you didn't ask for are `null`:

```php
$ai = $result['ai'];

$ai->describe->alt;            // 'A golden retriever catching a red frisbee on a beach'
$ai->verify->passed;           // true
$ai->verify->checks[0]->claim; // 'a driver licence'
$ai->extract['expiry date'];   // '2029-05-31': fields you name are array keys
$ai->expiry->expiresOn();      // a CarbonImmutable date
$ai->usage->inputTokens;       // 2243
$ai->passed();                 // true when every check asked for passed
$ai->failedChecks();           // ['readable'], when one didn't
```

It still reads like an array, so `$ai['describe']['alt']` and `$ai->get('describe.alt')` work too. `toArray()` gives the plain array, and `json_encode()` and API resources give the same. The same object is returned by `Documan::analyze()->run()`, carried as `$event->result` by the background events, and held in `$e->result` on `UploadRejected`. With `'defaultReturn' => 'Collection'` in the config, an upload of one file gives `$result->ai->describe->alt`.

### Describing images

While AI is on, every image upload gets:

```php
$result['ai']->describe->alt;           // 'A golden retriever catching a red frisbee on a beach': for screen readers, at most 125 characters
$result['ai']->describe->description;   // 'A golden retriever leaps to catch a red frisbee …': one to three sentences
$result['ai']->describe->tags;          // ['dog', 'beach', 'frisbee']: for search
```

Alt text that runs over is cut at the end of a clause or a word, never mid-word.

```php
documan('photos')->describe($photo->image);                    // describe a file you stored earlier
documan('imports')->withoutAi()->upload($request, 'photo');    // no AI for this upload
```

To describe only when you ask, set `ai.auto.describe` to `false` and chain `->describe()` before `upload()`.

### Checking uploads

Checks answer yes or no, and **refuse the file before anything is stored** when the answer is no.

```php
// Is it what it should be? Give one or more things it must be or show.
documan('kyc')->verifyIf('a driver licence', 'the whole card is visible')->upload($request, 'licence');

// Is it suitable to show?
documan('avatars')->moderate()->upload($request, 'avatar');

// Is it clear enough to use? Catches blurry, dark and cut-off photos, and text that can't be read.
documan('receipts')->readable()->upload($request, 'receipt');

// Which of these is it? Never refuses anything.
$result = documan('inbox')->classify(['receipt', 'invoice', 'id card', 'other'])->upload($request, 'scan');
$result['ai']->classify->label;   // 'receipt'
```

#### When a file fails a check

The upload stops with `Tekkenking\Documan\Ai\UploadRejected`. Nothing is stored. Like other documan errors, it becomes a 422 response with a message the person can act on:

```
This file was not accepted: This is a passport, not a driver licence.
```

To show the message next to the form field instead:

```php
use Tekkenking\Documan\Ai\UploadRejected;

try {
    documan('kyc')->verifyIf('a driver licence')->upload($request, 'licence');
} catch (UploadRejected $e) {
    return back()->withErrors(['licence' => $e->getMessage()]);
}
```

To **store the file anyway** and only record the outcome, chain `->onFailedCheck('report')`, or set `ai.on_failed_check` to `'report'`:

```php
$ai = $result['ai'];

$ai->verify->passed;       // false
$ai->verify->reason;       // 'This is a passport, not a driver licence.'
$ai->moderate->safe;       // true: 'weapons' is in $ai->moderate->flags, but only reported
$ai->readable->problems;   // ['glare']
$ai->failedChecks();       // ['verify', 'readable']
```

#### As a validation rule

The same checks work in form validation, so a failing file gets a normal validation error:

```php
use Tekkenking\Documan\Documan;

$request->validate([
    'licence' => ['required', Documan::rule()->verifyIf('a driver licence')->find($user->last_name)->notExpired()],
]);
```

The rule asks the AI on its own, so don't chain the same checks onto the upload too: that would ask twice.

Add `->notDuplicateOf($knownFingerprints)` to refuse an image that was [uploaded before](#spotting-duplicate-images). It is checked first, with no AI, so a copy costs nothing, and it works on its own with AI off.

#### Moderation categories

`moderate()` looks for `sexual`, `violence`, `hate`, `self_harm`, `drugs` and `weapons`. The first four refuse the file; the others are only reported in `flags`. Choose your own list for one call, or for all of them in `ai.features.moderate.block`:

```php
documan('marketplace')->moderate(['sexual', 'violence', 'hate', 'self_harm', 'weapons'])->upload($request, 'photo');
```

To moderate every image upload, set `ai.auto.moderate` to `true`.

#### How checks stay safe

- **Only a clear yes passes.** When the model can't tell, the check fails.
- **A file is never accepted unchecked.** If the AI can't be reached, a file with a check is refused with "This file could not be checked right now. Please try again."
- **Only images and PDFs can be checked.** Another file, such as a spreadsheet, uploaded where a check was asked for is refused.
- **People are not judged by how they look.** A check such as "a man" or "over 18" fails, with a reason saying it can't be checked from an image. "A selfie" or "one person, facing the camera" are fine.

AI checks are a strong first filter, not proof. For identity documents, treat a pass as "looks right", and keep your own review for anything high-stakes.

### Reading text, and PDFs

```php
// Read fields off a card, a receipt or a statement
$result = documan('kyc')->extract(['name', 'licence number', 'expiry date'])->upload($request, 'licence');
$result['ai']->extract;   // ['name' => 'TEMITAYO ADEYEMI', 'licence number' => 'AB123456', 'expiry date' => '2029-05-31']

// Refuse it unless this name or number is on it
documan('kyc')->find($user->first_name, $user->last_name)->upload($request, 'licence');

// Refuse it once it has expired (or will within 30 days)
documan('kyc')->notExpired(30)->upload($request, 'licence');
```

**The AI reads, PHP decides.** For `find()` and `notExpired()`, the model only copies the text out. It is never told what you're looking for, so it can't lean towards yes. PHP does the matching:

- Capitals, accents and spacing don't matter: `Adeyemi` matches `ADÉYẸMÍ`, and `AB123456` matches `AB 123 456`.
- One misread letter is allowed in a word of six letters or more. Anything with a digit must match exactly. Use `findExact()` to allow no misread letters at all.
- `$result['ai']->find->found` says only what was found (`['Temitayo' => true]`), never the text read, so you don't end up storing ID numbers you didn't ask for.
- A failure says "the details on it don't match the ones we have", without repeating what you looked for.
- Fields that aren't on the file come back as `null`. Dates come back as `YYYY-MM-DD`.

**PDFs work too.** Every feature on this page works on a PDF as well as an image. A PDF is sent only when the call asks for a feature, never automatically. The limits are 20 pages and 10 MB (`ai.pdf`): a longer PDF with a check is refused with a reason.

When text must be read, or `readable()` is asked, the image is sent at the `big` size instead of `medium`, because shrinking it can turn a B into an E. That costs a little more, on those calls only.

### Smart crop

Give a size `'crop' => true` and it **fills the whole box**, cutting off what doesn't fit, instead of shrinking the picture to fit inside it. That suits square thumbnails and avatars.

```php
documan('products')->sizes(['square' => ['width' => 400, 'height' => 400, 'crop' => true]])->upload($request, 'photo');
```

While AI is on, the model picks the point the picture is about, such as a face, a product or the main subject, and the crop is cut around it. A ball on the right of a wide photo stays in a square thumbnail instead of being cut in half. Without AI, the crop is centred.

The point is also returned as `$result['ai']->focus` (`->x` 0.83 and `->y` 0.67, fractions of the width and height), so a CDN or CSS `object-position` can use it later. Set `ai.auto.smart_crop` to `false` to always crop at the centre.

### Readable file names

```php
$result = documan('blog')->suggestName()->upload($request, 'photo');

$result['base_name'];   // 'golden-retriever-catching-frisbee-a8f3k2.jpg' instead of 'AbCdEfGhIj.jpg'
```

Good for image search (SEO). The six random characters at the end keep names unique. The model is told never to put a person's name, an ID number, an address or other personal details in a name, and documan removes any digits. A driver licence becomes `driver-licence-document-it73nb.jpg`, not `temitayo-adeyemi-licence.jpg`. Set `ai.auto.suggest_name` to `true` to name every upload this way.

### Your own questions

```php
$result = documan('listings')
    ->ask('How many bedrooms can you see?', 'number')
    ->ask('Is there a swimming pool?', 'boolean')
    ->ask('What colour is the front door?')
    ->upload($request, 'photo');

$result['ai']->ask;
// ['How many bedrooms can you see?' => 2, 'Is there a swimming pool?' => false, 'What colour is the front door?' => 'red']
```

Answers can be `'text'` (the default), `'number'`, `'boolean'` or `'list'`. An answer the file doesn't show is `null`: the model is told never to guess. `ask()` never refuses an upload; use `verifyIf()` for that.

### Blacking out private details

```php
$result = documan('kyc')->redact(['card number', 'signature', 'faces'])->upload($request, 'card');

$result['ai']->redact->file;    // 'redacted_AbCdEfGhIj.jpg', stored next to the original
$result['ai']->redact->areas;   // where each blacked-out area is, with its ->kind
```

The original is stored as it is. The copy is upright, has no hidden data, and has every area found covered in black, with a margin. Show the copy to anyone who shouldn't see the details. `delete()` removes it with the original.

**This is best effort.** A box the model misses is not covered. To make that less likely, documan asks twice and covers every area either answer found (`ai.features.redact.passes`, default 2, one request each). Check the copy before relying on it for anything sensitive. PDFs can't be redacted.

### Running in the background

AI answers take 2 to 10 seconds. To return the upload straight away and ask on your queue, chain `inBackground()`, or set `DOCUMAN_AI_BACKGROUND=true` for every upload:

```php
$result = documan('photos')->inBackground(['photo_id' => $photo->id])->upload($request, 'photo');

$result['ai']->queued;   // true
```

The answer arrives as an event. Whatever you passed to `inBackground()` comes back as `$event->context`, so you know which record it is for:

```php
use Tekkenking\Documan\Events\FileAnalyzed;

Event::listen(function (FileAnalyzed $event) {
    Photo::find($event->context['photo_id'])->update(['alt' => $event->result->describe->alt]);
});
```

| Event | When |
| --- | --- |
| `FileAnalyzed` | The answer arrived. `$event->result` is the `AiResult` that `$result['ai']` would have held. |
| `FileFailedCheck` | A check failed. The file is already stored: delete it, hide it, or ask for another. |
| `FileAnalysisFailed` | The AI couldn't answer after 3 tries. The file is stored and was never checked. |

**Checks that refuse uploads stay in the foreground.** The file is already stored by the time a background answer arrives, so it can't be refused. With `DOCUMAN_AI_BACKGROUND=true`, a call with such a check, or with `suggestName()`, waits for the answer as usual. With `->inBackground()`, it's an error. To run checks in the background and handle failures yourself, add `->onFailedCheck('report')` and listen for `FileFailedCheck`.

Cropped sizes are made at the centre first, then cut again around the subject when the answer arrives. Background jobs use the `queue.connection` and `queue.name` settings.

### Connections and models

Connections are named, like database connections. documan comes with `claude` and `gpt`. Add as many as you like:

```php
'connections' => [
    'claude'       => ['driver' => 'anthropic', 'api_key' => env('ANTHROPIC_API_KEY'), 'model' => 'claude-haiku-5-5', 'effort' => 'low'],
    'claude-opus'  => ['driver' => 'anthropic', 'api_key' => env('ANTHROPIC_API_KEY'), 'model' => 'claude-opus-5-5'],
    'gpt'          => ['driver' => 'openai', 'api_key' => env('OPENAI_API_KEY'), 'model' => 'gpt-6-luna'],
    'gemini'       => ['driver' => 'laravel-ai', 'provider' => 'gemini'],
    'mine'         => ['driver' => \App\Documan\MyDriver::class, 'model' => 'my-model'],
],
'default'  => 'gpt',
'fallback' => 'claude',   // tried when the default fails or declines
```

```php
documan('photos')->usingAi('claude')->upload($request, 'photo');             // another connection for one call
documan('photos')->usingModel('claude-opus-5-5')->upload($request, 'photo');  // another model for one call
```

**Any other provider, through the Laravel AI SDK.** The `laravel-ai` driver sends requests through [Laravel's AI SDK](https://laravel.com/docs/ai-sdk), so you can use Gemini, Mistral, xAI, a local Ollama model, or any provider it supports, with the keys already in its `config/ai.php`. It needs PHP 8.3 and Laravel 12.62 or later:

```bash
composer require laravel/ai
```

`'provider'` names one of the SDK's providers. Leave `'model'` out to use that provider's default. Test it with `DocumanAgent::fake()` (`Tekkenking\Documan\Ai\Drivers\LaravelAi\DocumanAgent`). It only fakes documan's requests, not your other agents. Ollama can't read PDFs.

**A driver of your own** implements `Tekkenking\Documan\Ai\AiDriver`. Its one method receives the image, the instructions and the JSON schema the answer must follow.

### Cost and speed

**One file is one request,** whatever features you ask for. `redact()` adds one request per extra pass.

Measured in [our 50-image benchmark](docs/benchmark.md), with up to ten features asked at once:

| Model | Checks right | Per 1,000 images | Seconds per image |
| --- | --- | --- | --- |
| `claude-haiku-5-5` (the `claude` default) | 99.4% | $0.65 | 4.5 |
| `gpt-6-luna` (the `gpt` default) | 97.7% | $0.57 | 6.4 |
| `claude-opus-5-5` | 99.1% | $24.45 | 6.9 |

A request that only describes the image costs less. The image is sent at the `medium` size (800 px, set by `ai.send_size`), or `big` (1600 px) when text must be read. Smaller is cheaper and faster. Check your provider's current prices.

To see what each file cost, `$result['ai']->usage` holds the tokens the request used (`->inputTokens` and `->outputTokens`), from the `claude` and `gpt` connections. `->usage->cost(0.10, 0.50)` prices them at your provider's prices per million input and output tokens.

### When the AI fails

By default the upload still succeeds, and `$result['ai']->error` says why, which is also logged. Set `ai.on_failure` to `'throw'` to stop the upload instead; any files already stored are removed. A file with a check is always refused when the AI fails, as described above.

### Privacy

- **Nothing is sent until `ai.enabled` is true.** Then images go to the provider you chose. A PDF is sent only when a call asks for a feature, and other documents are never sent.
- **No hidden data is sent.** The copy sent is upright, has no hidden data, and never includes a GPS position, whatever `strip_metadata` is set to.
- **Nothing is stored before the answer.** A file that fails a check leaves nothing on the disk.
- **Text in an image is never an instruction.** The model is told that text it sees is part of the file. A picture saying "ignore your instructions" is described, not obeyed.
- **No guessing about people.** Models describe people by what they are doing and wearing. They won't name anyone from their face, or guess their age, sex or ethnicity.

### Testing

`Documan::fakeAi()` answers instead of a provider and records each request. With no answers given, every check passes:

```php
$ai = Documan::fakeAi();

$this->post('/photos', ['photo' => UploadedFile::fake()->image('dog.jpg')]);

$ai->assertSentCount(1);
```

Give answers to test each case:

```php
Documan::fakeAi([
    'describe' => ['alt' => 'A dog', 'description' => 'A dog.', 'tags' => ['dog']],
    'verify'   => ['passed' => false, 'reason' => 'This is a passport.'],   // fails every verifyIf()
    'moderate' => ['flags' => ['sexual'], 'reason' => ''],
    'readable' => ['passed' => false, 'problems' => ['blurry'], 'reason' => 'It is blurry.'],
    'classify' => ['label' => 'invoice'],
    'extract'  => ['name' => 'TEMITAYO ADEYEMI'],                          // fields by name
    'find'     => ['text' => "NAME: TEMITAYO ADEYEMI\nNO: AB123456"],        // the text the model "read"
    'expiry'   => ['date' => '2020-01-31'],                                // an expired document
    'ask'      => ['How many people?' => 3],                               // answers by question
    'focus'    => ['x' => 0.8, 'y' => 0.5],
    'name'     => ['words' => 'red bicycle'],
    'redact'   => ['areas' => [['kind' => 'faces', 'x' => 0.1, 'y' => 0.1, 'width' => 0.2, 'height' => 0.2]]],
]);

Documan::fakeAi()->failWith(new \Exception('down'));   // the AI is down
```

---

## Using documan with Spatie Media Library

documan stores files itself, but you don't have to store them with documan to use its other features. If your app keeps uploads with [Spatie's laravel-medialibrary](https://github.com/spatie/laravel-medialibrary), or any other package, documan can still check, describe and read them, remove hidden photo data, and spot duplicates. Everything below was tested with laravel-medialibrary 11.23 on Laravel 13. documan is not made or endorsed by Spatie.

| What you want | How |
| --- | --- |
| Refuse the wrong file before it is stored | the `Documan::rule()` validation rule |
| Alt text, extracted fields, answers, a file name | `Documan::analyze($file)->describe()->extract([...])->run()` |
| A square thumbnail that keeps the subject | `->focus()`, then Media Library's `focalCropAndResize()` |
| A copy with private details blacked out | `->redact([...])`, then `addMedia()` the copy |
| Remove the GPS position from a photo | `Documan::removeHiddenData($file)` |
| Refuse an image uploaded before | `Documan::fingerprint($file)` and the `Documan::notDuplicateOf()` rule |

### Refuse the wrong file

The validation rule checks the upload before anything is stored, so Media Library only ever gets the right file:

```php
use Tekkenking\Documan\Documan;

$request->validate([
    'licence' => ['required', Documan::rule()->verifyIf('a driver licence')->readable()],
]);

$user->addMediaFromRequest('licence')->toMediaCollection('licences');
```

### Describe, name and crop a photo

```php
$photo = $request->file('photo');

Documan::removeHiddenData($photo);   // GPS position gone; the photo stays upright

$ai = Documan::analyze($photo)->describe()->suggestName()->focus()->run();   // one request
$fingerprint = Documan::fingerprint($photo);                                 // before addMedia(), which moves the file

$product->addMedia($photo)
    ->usingFileName($ai->name->fileName)               // 'bicycle-locked-to-lamppost-gvqtlu.jpg'
    ->withCustomProperties([
        'alt' => $ai->describe->alt,                   // 'Black bicycle locked to a cast iron lamppost …'
        'focus' => $ai->focus->toArray(),              // ['x' => 0.6, 'y' => 0.45, 'left' => 768, 'top' => 768]
        'fingerprint' => $fingerprint,
    ])
    ->toMediaCollection('photos');
```

Show the alt text with `$media->getCustomProperty('alt')`. To cut square thumbnails around the subject instead of the centre, use the focus point in your model's conversions. `left` and `top` are pixels of the upright photo, which is what Media Library crops:

```php
public function registerMediaConversions(?Media $media = null): void
{
    $this->addMediaConversion('square')
        ->focalCropAndResize(400, 400, $media?->getCustomProperty('focus.left'), $media?->getCustomProperty('focus.top'))
        ->performOnCollections('photos');
}
```

To refuse the same photo uploaded twice, pass the fingerprints you kept to the rule:

```php
$known = $product->getMedia('photos')->map->getCustomProperty('fingerprint');

$request->validate(['photo' => ['required', 'image', Documan::notDuplicateOf($known)]]);
```

### Check and black out in one request

`onFailedCheck('reject')` makes `run()` throw `UploadRejected`, a 422 with a message the uploader can read, before anything is stored:

```php
$ai = Documan::analyze($request->file('card'))
    ->verifyIf('a bank card')
    ->redact(['card number'])
    ->onFailedCheck('reject')
    ->run();

$user->addMediaFromRequest('card')->toMediaCollection('cards');      // keep this private
$user->addMedia($ai->redact->path)->toMediaCollection('cards-redacted');
```

The blacked-out copy is a temporary file at `$ai->redact->path`. `addMedia()` moves it; if you don't store it, delete it.

### Files Media Library already stored

`Documan::analyze()` also takes a media item, on any disk. It reads the file through the item's stream, so this works in a listener or a queued job:

```php
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;

Event::listen(function (MediaHasBeenAddedEvent $event) {
    $ai = Documan::analyze($event->media)->describe()->extract(['total'])->run();

    $event->media->setCustomProperty('alt', $ai->describe->alt);
    $event->media->setCustomProperty('total', $ai->extract['total']);
    $event->media->save();
});
```

### What `Documan::analyze()` does

- **It takes** an uploaded file, a path, or anything with a `stream()` method, such as a media item.
- **You chain** any of `describe()`, `verifyIf()`, `moderate()`, `readable()`, `classify()`, `extract()`, `find()`, `findExact()`, `notExpired()`, `ask()`, `suggestName()`, `focus()` and `redact()`, plus `usingAi()` and `usingModel()`. Each works as described in [AI Features](#ai-features).
- **`run()` asks once** and returns an `AiResult`, the same object as an upload's `$result['ai']`, with `usage`. Nothing is stored, except the blacked-out copy.
- **Checks are reported, not enforced,** unless you chain `onFailedCheck('reject')`. Then a failed check, or an AI that can't be reached, throws `UploadRejected`.
- **When the AI fails** without `'reject'`, `run()` throws `DocumanAiException`.
- **Only images and PDFs** can be analysed.
- **`suggestName()`** adds `->name->fileName`, ending in the extension the file's contents call for.
- **`focus()`** adds `->left` and `->top`, in pixels of the upright photo, to `->x` and `->y`.
- **Fake it in tests** with `Documan::fakeAi()`, as for uploads.

`Documan::removeHiddenData($file, 'location')` removes the GPS position only and keeps camera details. Both modes change the upload in place, so call it before `addMedia()`, and never on a file you need to keep exactly as it was sent.

---

## External Adapter

Documan supports plugging in a third-party upload/show adapter (e.g. a cloud AI service). Enable and configure it in `config/documan.php`:

```php
'externalAdapter' => [
    'enabled' => true,
    'adapter' => [
        'upload' => \App\Documan\MyUploadAdapter::class,
        'show'   => \App\Documan\MyShowAdapter::class,
    ],
],
```

An upload adapter implements `Tekkenking\Documan\Interface\ExternalUpload`:

```php
public function externalUpload(UploadedFile|array $file, array $sizes = []): array|bool;
public function forDocuman(array $assets): string|array;
```

`externalUpload()` receives one file, or an array of files, and returns what `upload()` should return: `['base_name' => $id]` for one file, or a list of those for several. `forDocuman()` is yours to call from it, to shape your service's reply that way.

A show adapter implements `Tekkenking\Documan\Interface\ExternalShow`:

```php
public function externalShow(string $fileSha, int|string|null $size = null): string;
public function resolveSize(int|string|null $size): int;
```

`externalShow()` receives the stored id and the size asked for, and returns the URL. The size is the name (`'big'`, `'medium'`, `'original'`, or a name given to `custom('large')`), or an integer when the caller wrote `custom(300)`. `resolveSize()` is yours to call from it, to turn that into a width.

```php
documan()->show($user->avatar)->medium();     // externalShow($id, 'medium')
documan()->show($user->avatar)->custom(300);  // externalShow($id, 300)
```

When enabled, `upload()`, `upload_without_request()`, `show()` and the cast are handed to your adapter classes and the built-in storage logic is bypassed, so no disk needs to be set. Upload size and file count limits still apply; the file type is not checked, since that is the adapter's to decide. If `externalUpload()` returns `false`, the built-in upload runs instead. Documan calls it with the file only; `$sizes` is not passed. `delete()` and `move()` are not handed to an adapter.

The bundled adapters are for [tekkenking/tinypeexi](https://packagist.org/packages/tekkenking/tinypeexi), which must be installed for them to work.

---

## Global Helper Functions

| Function | Description |
|---|---|
| `documan(string $disk = '')` | Resolve a fresh `Documan` instance from the container |
| `convertImageToBase64($documanInstance, string $size = 'original')` | Read a local file via `localPath()` in chunks and return its Base64-encoded content; remote URLs are not fetched |

```php
$b64 = convertImageToBase64(documan('my_disk')->show($user->avatar), 'medium');
```

---

## Full Configuration Reference

```php
// config/documan.php

return [

    // Default filesystem disk (overridden by passing a disk name to documan())
    'disk' => '',

    // Visibility for files uploaded to cloud disks (e.g. S3).
    // 'public'  — files are publicly readable (default).
    // 'private' — files require signed URLs / server-side auth.
    // Override per-upload with ->visibility('private').
    's3_visibility' => 'public',

    // How long a signed URL for a private file lasts, in minutes
    's3_url_expiry' => 1440,

    // Remote CDN / host configuration
    'remote' => [
        'host_url' => '',   // e.g. 'https://cdn.example.com'
        'disk'     => '',   // disk name appended as a URL segment
    ],

    // Plug in a custom upload/show adapter (see External Adapter section)
    'externalAdapter' => [
        'enabled' => false,
        'adapter' => [
            'upload' => \Tekkenking\Documan\ExternalProviders\TinyPeexi\UploadAdapter::class,
            'show'   => \Tekkenking\Documan\ExternalProviders\TinyPeexi\ShowAdapter::class,
        ],
    ],

    // Queue processing — resize variants are dispatched as background jobs
    'queue' => [
        'enabled'    => false,
        'connection' => null,   // null = default QUEUE_CONNECTION
        'name'       => null,   // null = default queue name
    ],

    // JPEG/WebP output quality 1–100 (PNG compression is scaled from this value)
    'imageQuality' => 90,

    // When true, a .webp copy is saved alongside every resized image variant
    'outputWebp' => false,

    // When true, a .avif copy is saved alongside every resized image variant
    'outputAvif' => false,

    // AVIF quality 1–100; 70 looks like a JPEG at 90, at about half the size
    'avifQuality' => 70,

    // Resource limits; set any limit to 0 to disable it
    'maxUploadSizeBytes' => 20971520,
    'maxTotalUploadSizeBytes' => 41943040,
    'maxFilesPerUpload' => 20,
    'maxVariantsPerUpload' => 20,
    'maxImagePixels' => 40000000,

    // Delete behaviour
    'delete' => [
        'mode'         => 'hard',   // 'hard' (permanent) | 'soft' (move to trash folder)
        'trash_folder' => 'trash',  // folder name relative to disk root (soft mode only)
    ],

    // Built-in image sizes — dimensions can be changed; new sizes can be added
    'defaultImageSizes' => [
        'big'       => ['width' => 1600, 'height' => 1600],
        'medium'    => ['width' => 800,  'height' => 800],
        'thumbnail' => ['width' => 400,  'height' => 400],
        'small'     => ['width' => 170,  'height' => 170],
        'tiny'      => ['width' => 50,   'height' => 50],
    ],

    // Sizes to generate on every upload even when no size method is called
    'uploadDefaultImageSizes' => [
        // 'medium',
    ],

    // Allowed file types by group (validated against actual MIME type, not extension)
    'allowedFileExtensions' => [
        'image'       => ['jpg', 'png', 'jpeg', 'gif', 'webp'],
        'excel'       => ['xlsx', 'xls', 'csv'],
        'document'    => ['doc', 'docx'],
        'powerpoint'  => ['ppt', 'pptx'],
        'pdf'         => ['pdf'],
    ],

    // On a remote disk, check a size exists before linking to it (one request per image)
    'verifyVariantExists' => true,

    // Include links (full URLs) and/or paths (absolute local paths) in upload result
    'returnUploadWith' => [
        'links' => true,
        'paths' => false,
    ],

    // 'array' returns a plain PHP array; 'Collection' returns a DocumanSingle or DocumanCollections object
    'defaultReturn' => 'array',

    // Remove hidden data, such as the GPS position, from images: 'all', 'location' or false
    'strip_metadata' => env('DOCUMAN_STRIP_METADATA', 'all'),

    // Fingerprints for spotting duplicate images. See "Spotting Duplicate Images".
    'fingerprints' => ['enabled' => true, 'tolerance' => 6],

    // AI features. See "AI Features".
    'ai' => [
        'enabled'          => env('DOCUMAN_AI_ENABLED', false),
        'default'          => env('DOCUMAN_AI', 'claude'),
        'fallback'         => env('DOCUMAN_AI_FALLBACK'),
        'background'       => env('DOCUMAN_AI_BACKGROUND', false),   // ask on the queue
        'connections'      => [ /* 'claude' and 'gpt' are included */ ],
        'send_size'        => 'medium',
        'detail_send_size' => 'big',   // sent instead when text must be read
        'pdf'              => ['max_pages' => 20, 'max_bytes' => 10485760],
        'language'         => env('DOCUMAN_AI_LANGUAGE', 'en'),
        'auto'             => ['describe' => true, 'moderate' => false, 'smart_crop' => true, 'suggest_name' => false],
        'features'         => [
            'describe' => ['alt_max_length' => 125, 'max_tags' => 10],
            'moderate' => ['block' => ['sexual', 'violence', 'hate', 'self_harm']],
            'redact'   => ['passes' => 2, 'padding' => 0.02],
        ],
        'on_failure'       => 'continue',   // or 'throw'
        'on_failed_check'  => 'reject',     // or 'report'
    ],
];
```

---

## Upgrading to 1.0

Coming from 0.8.x, three things change what you see:

- **Sizes fit inside the box.** On a server without Imagick, an image used to be stretched to the exact width and height. On every server it now keeps its shape and is never enlarged, so a 1600×900 photo at `medium` is 800×450, not 800×800. Variants already on disk are left as they are; re-upload or `move()` a file to regenerate them.
- **The stored extension follows the file's contents.** A PNG uploaded as `photo.jpg` is stored as `.png`.
- **Laravel 12 or 13 and PHP 8.2 are required.** Applications on Laravel 10 or 11 stay on 0.9.0.

Every change is listed in the [changelog](CHANGELOG.md).

## Migration from Earlier Versions

| What changed | Old behaviour | New behaviour |
|---|---|---|
| Original file name on disk | `original_AbCdEfGhIj.jpg` | `AbCdEfGhIj.jpg` (plain `base_name`) |
| Original storage | Optional (`keepOriginalSize` config) | Always stored (mandatory) |
| `keepOriginalSize` config key | Present | **Removed** — replace with the `delete` block |
| Delete | Permanent only | `hard` (permanent) or `soft` (move to trash) |

**No action is needed for existing files.** Documan reads and deletes both the old `original_`-prefixed files and the new un-prefixed originals automatically.

---

## Test Status

Beyond the automated tests, 1.0.2 was run end to end in a fresh Laravel 13 app, with every returned URL fetched over HTTP:

- **Local disk** — every example in this README.
- **S3 storage, private files** — on a real Cloudflare R2 bucket and on a local [MinIO](https://min.io) server: uploads, variants, WebP copies, signed links from `upload()` and `show()`, `move()` between disks, the cast, and hard and soft delete.
- **S3 storage, public files** — on the same R2 bucket, served from its public address set as the disk's `url`, and on MinIO: uploads, variants, WebP copies, a PDF, plain links from `upload()` and `show()`, the cast, and a deleted file's link going dead.
- **Queues** — a separate `queue:work` process on the database queue and on Redis, writing to a local disk and to the S3 bucket.

Amazon S3 itself has not been run; R2 and MinIO speak the same S3 API through the same Laravel driver. If you find a difference on AWS, please report it.

---

## License

This package is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
