# Documan — Laravel File Upload & Display Manager

[![Latest Version on Packagist](https://img.shields.io/packagist/v/tekkenking/documan.svg?style=flat-square)](https://packagist.org/packages/tekkenking/documan)
[![Total Downloads](https://img.shields.io/packagist/dt/tekkenking/documan.svg?style=flat-square)](https://packagist.org/packages/tekkenking/documan)
[![PHP Version](https://img.shields.io/packagist/php-v/tekkenking/documan.svg?style=flat-square)](https://packagist.org/packages/tekkenking/documan)
[![License](https://img.shields.io/packagist/l/tekkenking/documan.svg?style=flat-square)](LICENSE)
[![Tests](https://github.com/tekkenking/documan/actions/workflows/tests.yml/badge.svg)](https://github.com/tekkenking/documan/actions/workflows/tests.yml)

Upload a file once, get back every size you need, on any Laravel disk. Like Cloudinary, but on storage you control.

```php
$result = documan('s3')->small()->thumbnail()->medium()->upload($request, 'avatar');

$user->update(['avatar' => $result['base_name']]);

documan('s3')->show($user->avatar)->medium();   // the URL
```

Or let a cast do it:

```php
protected $casts = ['avatar' => DocumanCast::class.':s3:small|thumbnail|medium'];

$user->avatar = 'avatar';      // the file input's name
$user->save();                 // uploads and resizes
echo $user->avatar->medium();
```

## Features

- **Any disk**: local, S3 or S3-compatible. [Tested on real S3 storage](#test-status).
- **Named sizes**: five built in, plus your own, fitted or cropped.
- **Eloquent cast**, **soft deletes**, **CDN URLs**, **queued resizing**.
- **WebP and AVIF copies** of every size, for smaller files.
- **Validation rules** for file type, duplicates and AI checks.
- **Photo privacy**: the GPS position is removed before storing, without re-encoding.
- **Duplicate detection**: a fingerprint for every image, no AI.
- **AI, optional** (Claude, GPT, or any Laravel AI SDK provider): alt text, refuse the wrong file, read text off images and PDFs, smart crop, readable file names, black out private details. 99.4% right on [a 50-image benchmark](docs/benchmark.md), $0.65 per 1,000 images with Claude Haiku.
- **Works with Spatie Media Library.**
- **A skill for AI coding assistants**, offered by Laravel Boost.

## Contents

- [Installation](#installation)
- [Uploading](#uploading)
- [Sizes](#sizes)
- [Showing a File](#showing-a-file)
- [Deleting a File](#deleting-a-file)
- [Validation Rules](#validation-rules)
- [Using the Cast](#using-the-cast)
- [WebP and AVIF Copies](#webp-and-avif-copies)
- [S3, Visibility, CDN and Queues](#s3-visibility-cdn-and-queues)
- [Hidden Photo Data](#hidden-photo-data)
- [Spotting Duplicate Images](#spotting-duplicate-images)
- [AI Features](#ai-features)
- [Using documan with Spatie Media Library](#using-documan-with-spatie-media-library)
- [AI Coding Assistants](#ai-coding-assistants)
- [External Adapter](#external-adapter)
- [Global Helper Functions](#global-helper-functions)
- [Full Configuration Reference](#full-configuration-reference)
- [Upgrading](#upgrading)
- [Test Status](#test-status)

---

## Installation

Needs PHP 8.2+, Laravel 12 or 13, `ext-fileinfo`, and `ext-imagick` (preferred) or `ext-gd` for resizing. With GD, add `ext-exif` to turn phone photos upright.

```bash
composer require tekkenking/documan
php artisan vendor:publish --provider="Tekkenking\Documan\DocumanServiceProvider"   # config/documan.php
```

---

## Uploading

```php
$result = documan('my_disk')->small()->thumbnail()->medium()->upload($request, 'avatar');

$user->avatar = $result['base_name'];   // store base_name, never a URL
```

`$result`:

```php
[
    'fileType'    => 'image',
    'base_name'   => 'AbCdEfGhIj.jpg',               // the original, always stored
    'variations'  => [
        'original'  => 'AbCdEfGhIj.jpg',
        'small'     => 'small_AbCdEfGhIj.jpg',
        'thumbnail' => 'thumbnail_AbCdEfGhIj.jpg',
        'medium'    => 'medium_AbCdEfGhIj.jpg',
    ],
    'links'       => [                               // one URL per variation
        'original'  => 'https://example.com/storage/my_disk/AbCdEfGhIj.jpg',
        'medium'    => 'https://example.com/storage/my_disk/medium_AbCdEfGhIj.jpg',
        // ...
    ],
    'fingerprint' => 'c3e1f0a8b4d29e07',             // images only
    // With outputWebp / outputAvif on, each size's copies:
    'copies'      => ['medium' => ['webp' => 'medium_AbCdEfGhIj.webp', 'avif' => 'medium_AbCdEfGhIj.avif']],
    'copy_links'  => ['medium' => ['webp' => 'https://...', 'avif' => 'https://...']],
]
```

Or as a typed object, with `'defaultReturn' => 'object'` in `config/documan.php`:

```php
$result = documan('my_disk')->medium()->upload($request, 'avatar');

$result->baseName;                          // 'AbCdEfGhIj.jpg'
$result->link('medium');                    // the medium size's URL; link() is the original's
$result->link('medium', 'avif');            // its AVIF version, or the medium size if none was made
$result->link('medium', ['avif', 'webp']);  // the first of these that was made
$result->variations;                        // ['original' => ..., 'medium' => ...]
$result->fingerprint;
$result->ai?->describe->alt;
$result->meta;                              // any other keys, such as an external adapter's
$result['base_name'];                       // still reads like the array

// Every stored version: the original, each size, and their WebP / AVIF copies
foreach ($result->copies() as $copy) {
    $copy->size;  $copy->format;  $copy->name;  $copy->link;   // 'medium', 'avif', 'medium_AbCd.avif', 'https://…'
}
$result->copies()->hasFormat('avif');                      // any AVIF version
$result->copies()->hasFormats(['avif', 'png']);            // all of these formats
$result->copies()->hasSize('medium');
$result->copies()->hasSizes(['medium', 'large', 'w800']);  // all of these sizes
$result->copies()->size('medium')->hasFormat('avif');      // medium's AVIF
$result->copies()->format('webp')->count();
```

Several files give a list of them. `move()` returns them too. With `copyFallback` off, `link()` throws instead of falling back.

More ways to upload:

```php
// Store the original and every size in one format: jpg, png, webp or avif
documan('my_disk')->as('webp')->medium()->upload($request, 'photo');

// A file object instead of a request (tests, jobs)
documan('my_disk')->medium()->upload_without_request($uploadedFile);

// Copy a stored file from another disk, making the sizes asked for
documan('destination')->thumbnail()->move('AbCdEfGhIj.jpg', 'source_disk');

// Sizes of your own, or built-in ones by name
documan('my_disk')->sizes(['large' => ['width' => 1200, 'height' => 900], 'medium'])->upload($request, 'photo');

// Only these types for this upload, in place of allowedFileExtensions (content must still match)
documan('my_disk')->extensions('jpg', 'png', 'avif')->upload($request, 'photo');

// Types documan doesn't recognise: matched on the extension, which the uploader controls
documan('my_disk')->addExtension(['zip', 'txt'])->upload($request, 'file');   // fileType 'others'

// Links and local paths in the result
documan('my_disk')->returnWithLinks(true)->returnWithPaths(true)->upload($request, 'photo');
// $result['paths']['medium'] => '/var/www/storage/app/my_disk/medium_AbCdEfGhIj.jpg'
```

Good to know:

- **The extension follows the contents.** A PNG sent as `photo.jpg` is stored as `.png`.
- **`as()` re-encodes the original** to store it in another format. PNG makes photos much bigger; JPEG turns see-through areas white; a GIF keeps its first frame; AVIF is slow to make. The GPS position is still removed, and documents are stored as they are.
- **iPhone photos (HEIC) are stored as JPEG,** turned upright, since browsers can't show HEIC. This needs Imagick with HEIC support; without it, `Documan::fileType('image')` asks the user for a JPEG instead.
- **A failed upload leaves nothing behind.** Anything already stored by that call is removed.
- **Limits, on by default** (`0` turns one off): 20 MiB per file, 40 MiB per upload, 20 files, 20 sizes, 40 million pixels.
- **File names** passed to `move()`, `delete()` and size names can't contain `/`, `\`, `..` or control characters.
- `addExtension()` never allows `php`, `phtml`, `phar` or other types a web server may run.
- `'defaultReturn'`: `'array'` (the default in 1.x), `'object'` (the typed `UploadResult` above), or `'Collection'` (the older `DocumanSingle` / `DocumanCollections` objects).

---

## Sizes

| Size | Box | Method |
|---|---|---|
| big | 1600 × 1600 | `->big()` |
| medium | 800 × 800 | `->medium()` |
| thumbnail | 400 × 400 | `->thumbnail()` |
| small | 170 × 170 | `->small()` |
| tiny | 50 × 50 | `->tiny()` |

```php
->medium()                                                  // fits inside 800×800: a 1600×900 photo becomes 800×450
->medium(['width' => 600, 'height' => 400])                 // another box for this call
->medium(['width' => 400, 'height' => 400, 'crop' => true]) // fills the box, cutting off the rest
->custom(280, 400)                                          // a size named 'custom'
```

- Pictures keep their shape, are never enlarged, and are turned upright first.
- Change the boxes in `defaultImageSizes`. Make sizes on every upload with `uploadDefaultImageSizes`.
- With AI on, a cropped size is cut around the subject. See [Smart crop](#smart-crop).

---

## Showing a File

```php
$doc = documan('my_disk')->show($user->avatar);

$doc->medium;                // string URL
$doc->medium();              // prints as the URL in Blade; ->first() gives the string
$doc->original();
$doc->custom('large');       // a size you named
$doc->as('avif')->medium;    // the medium size's .avif copy; see WebP and AVIF Copies
documan('my_disk')->show($user->avatar, true)->medium();   // the file name, not the URL

$doc->getExtension();        // 'jpg'
$doc->getType();             // 'image', 'pdf', 'document', 'excel', 'powerpoint' or 'other'
$doc->mimeType();            // 'image/jpeg'
$doc->localPath('medium');   // '/var/www/storage/app/my_disk/medium_AbCdEfGhIj.jpg'
$doc->showFileName();        // 'AbCdEfGhIj.jpg'
```

A size that was never made gives the original. On S3 that costs one request per image; set `'verifyVariantExists' => false` to skip it (a missing size then gives a broken link).

---

## Deleting a File

```php
documan('my_disk')->delete($user->avatar);                         // original, every size, WebP/AVIF copies
documan('my_disk')->delete([$user->avatar, $user->cover]);         // several
documan('my_disk')->delete($user->avatar, ['large', 'icon']);      // plus sizes you named yourself
```

```php
// config/documan.php
'delete' => [
    'mode'         => 'hard',    // 'soft' moves files to the trash folder instead
    'trash_folder' => 'trash',
],
```

---

## Validation Rules

Every rule comes from `Documan::`. Nothing is stored until your controller uploads.

```php
use Tekkenking\Documan\Documan;

$request->validate([
    // The kind of file, judged by its content, not its name
    'avatar'  => ['required', Documan::fileType('image')],
    'report'  => ['required', Documan::fileType('pdf', 'document')],
    'any'     => ['required', Documan::fileType()],              // any kind in your config

    // Your own list instead of allowedFileExtensions, for this rule only
    'photo'   => ['required', Documan::fileType('image')->extensions('jpg', 'png', 'avif')],

    // Not an image uploaded before (no AI)
    'receipt' => ['required', Documan::fileType('image'), Documan::notDuplicateOf($knownFingerprints)],

    // AI checks on an image or PDF
    'licence' => ['required', Documan::rule()
        ->notDuplicateOf($knownFingerprints)   // checked first, with no AI
        ->verifyIf('a driver licence')
        ->readable()
        ->find($user->last_name)
        ->notExpired(30)],
]);
```

| Kind | Allows |
|---|---|
| `image` | JPEG, PNG, GIF, WebP, AVIF, HEIC (stored as JPEG) |
| `pdf` | PDF |
| `document` | DOC, DOCX |
| `excel` | XLS, XLSX, CSV |
| `powerpoint` | PPT, PPTX |

`Documan::rule()` methods:

| Method | Fails when |
|---|---|
| `verifyIf('a driver licence', ...)` | it isn't, or doesn't show, what you describe |
| `moderate($categories = null)` | it shows blocked content; see [Moderation](#checking-uploads) |
| `readable()` | it's blurry, dark, cut off or covered by glare |
| `find('Temitayo', ...)` | that text isn't on it (capitals, accents, spacing ignored) |
| `findExact('AB123456', ...)` | that text isn't on it exactly |
| `notExpired($minDays = 0)` | it has expired, or will within `$minDays` days |
| `notDuplicateOf($fingerprints)` | it matches an earlier upload; works with AI off |
| `usingAi('claude')`, `usingModel('claude-opus-5-5')` | choose the AI for this rule |

Messages:

```text
Documan::fileType()        The avatar must be a valid file type. Allowed types: image.
                           The avatar is a HEIC photo, which can't be opened here. Please upload it as a JPEG or PNG.
notDuplicateOf()           This image has already been uploaded.
Documan::rule()            This file was not accepted: This is a passport, not a driver licence.
                           The licence must be an image or a PDF.
                           The licence could not be checked right now. Please try again.   (AI down: never accepted unchecked)
```

- `Documan::notDuplicateOf()` passes a file that isn't an image: pair it with `Documan::fileType('image')`.
- All AI checks in one rule share one request. Don't chain the same checks onto `upload()` too, or you pay twice.
- `fileType()` passes only types in your config's `allowedFileExtensions`, so it agrees with `upload()`. With `->extensions(...)` on the rule, give the upload the same list: `documan()->extensions('jpg', 'png', 'avif')->upload(...)`.
- `new DocumanFile('image')` still works; it's the same rule as `Documan::fileType('image')`.

---

## Using the Cast

```php
use Tekkenking\Documan\DocumanCast;

protected $casts = [
    'avatar' => DocumanCast::class.':my_disk',                          // disk only
    'avatar' => DocumanCast::class.':my_disk:small|thumbnail|medium',   // with sizes
    'avatar' => DocumanCast::class.':remote_my_disk',                   // URLs from the CDN host
    'image'  => DocumanCast::class.':tinypeexi:medium:image_asset_id',  // also keep the asset id
];
```

```php
$user->avatar = 'avatar';        // the input name in the current request
$user->save();                   // uploads; base_name goes in the column

echo $user->avatar->medium();    // URL
{{ $user->avatar->small }}       {{-- the same, as a property --}}

$user->toArray()['avatar'];      // 'AbCdEfGhIj.jpg', as stored; toJson() too
```

With an external adapter such as TinyPeexi's, give a third option: the column that keeps each upload's asset id (a nullable string column you add). An upload fills both columns, and showing passes the asset id to the adapter, so two uploads of the same file each show their own thumbnails. Setting a different file name by hand clears it.

```php
documan()->show($sha)->withAssetId($assetId)->medium();   // the same, without the cast
```

---

## WebP and AVIF Copies

```php
// config/documan.php
'outputWebp'  => true,   // medium_photo.jpg → also medium_photo.webp
'outputAvif'  => true,   // medium_photo.jpg → also medium_photo.avif
'avifQuality' => 70,     // AVIF needs its own: at 90 it's as big as the JPEG
```

```blade
@php($doc = documan('public')->show($photo))
<picture>
    <source srcset="{{ $doc->as('avif')->medium }}" type="image/avif">
    <source srcset="{{ $doc->as('webp')->medium }}" type="image/webp">
    <img src="{{ $doc->medium }}" alt="">
</picture>
```

`as()` gives the copy's link, signed for its own name when the file is private. Changing `.jpg` to `.avif` in a signed link breaks the signature; `as()` doesn't.

```php
// config/documan.php
'copyFallback' => true,   // no copy in that format: show the size itself
                          // false: throw a DocumanException, to find the gap in development
```

A copy is missing when `outputAvif` was off at upload, or for a format documan makes no copies in, such as `as('png')`.

Right after an upload, the copies are in the result: `$result['copy_links']['medium']['avif']`, or `$result->link('medium', 'avif')` with `'defaultReturn' => 'object'`. `as(['avif', 'webp'])` shows the first that exists. `as()` works with `localPath()` too: `$doc->as('avif')->localPath('medium')`.

1200-pixel photos on Imagick:

| Format | Size | Similarity to the original | Time |
|---|---|---|---|
| JPEG at 90 | 305 KB | 0.990 | 0.06 s |
| WebP at 90 | 259 KB (−15%) | 0.991 | 0.3 s |
| AVIF at 70 | 163 KB (−47%) | 0.986 | 0.7 s |

- Off by default: each copy is another file per size, and AVIF slows uploads. Turn them on when your pages use them.
- Only resized sizes get copies, not the original. `delete()` and failed uploads remove them.
- AVIF uploads are accepted too. Their sizes are stored as AVIF, at `avifQuality`.
- AVIF needs Imagick or GD built with AVIF. Without it the copy is skipped and a warning logged, and an AVIF upload that asks for sizes is refused with the reason. Check:

```bash
php -r 'var_dump(extension_loaded("imagick") ? Imagick::queryFormats("AVIF") : (bool) (imagetypes() & IMG_AVIF));'
```

---

## S3, Visibility, CDN and Queues

```php
// Any disk in config/filesystems.php, including S3 and S3-compatible ones
documan('s3')->medium()->upload($request, 'avatar');

// Private files
documan('s3')->visibility('private')->medium()->upload($request, 'document');
documan('s3')->visibility('private')->show($file)->medium();   // a signed URL, valid s3_url_expiry minutes

// URLs from a CDN host instead of the disk
documan()->remoteDisk()->show($user->avatar)->medium();                                 // 'remote' in config
documan()->remoteDisk('my_disk', 'https://cdn.example.com')->show($user->avatar)->medium();
```

```php
// config/documan.php
's3_visibility' => 'public',        // or 'private'; ignored by local disks
's3_url_expiry' => 1440,            // minutes
'remote'        => ['host_url' => 'https://cdn.example.com', 'disk' => 'my_disk'],
'queue'         => ['enabled' => true, 'connection' => null, 'name' => null],   // resize on the queue
```

- Private files: `upload()`'s `links` are signed too, and expire. Store `base_name` and call `show()` for a fresh URL.
- If a driver can't sign URLs, a warning is logged and the plain URL is returned.
- On a remote disk, `localPath()` gives the URL and the `paths` key is `null`.
- With the queue on, the original is stored first, then each size is made in its own job.

---

## Hidden Photo Data

Phone photos carry hidden data, often the GPS position they were taken at. documan removes it before storing.

```php
// config/documan.php
'strip_metadata' => env('DOCUMAN_STRIP_METADATA', 'all'),   // 'all', 'location' or false
```

```php
documan('photos')->stripMetadata('location')->upload($request, 'photo');   // GPS only, for this upload
documan('archive')->keepMetadata()->upload($request, 'scan');              // nothing removed
```

| Value | Removes | Keeps |
|---|---|---|
| `'all'` (default) | everything hidden | the orientation |
| `'location'` | the GPS position | camera details, orientation |
| `false` | nothing | everything |

- The pixels are never re-encoded. The original and every size are made from the cleaned copy.
- JPEG (including iPhone's extra images), PNG, WebP, AVIF and HEIC are cleaned. GIFs are stored as they are.
- An AVIF or HEIC whose hidden data documan can't find is refused, not stored with it.
- If the GPS section can't be read safely in `'location'` mode, `'all'` is used.
- A config published before 1.1 has no key and removes the GPS position only.

---

## Spotting Duplicate Images

Every image gets a 16-character **fingerprint** that survives resizing and re-saving. No AI.

```php
$result = documan('receipts')->upload($request, 'receipt');
$receipt->fingerprint = $result['fingerprint'];   // 'c3e1f0a8b4d29e07'

$known = Receipt::where('user_id', $user->id)->pluck('fingerprint');

// Refuse a copy in validation
$request->validate(['receipt' => ['required', Documan::fileType('image'), Documan::notDuplicateOf($known)]]);

// ...or on the upload
documan('receipts')->rejectDuplicateOf($known)->upload($request, 'receipt');

// The fingerprint of any file, without storing it: an upload, a path or a Media Library item
Documan::fingerprint($request->file('receipt'));   // null when it isn't an image

Documan::isDuplicate($a, $b);                      // compare two
```

- **Catches** the same picture resized, re-compressed, converted or cleaned.
- **Misses** cropped, rotated or edited copies, and photos of a screen.
- Plain, mostly one-colour images can match each other.
- `'fingerprints' => ['enabled' => true, 'tolerance' => 6]`: how many of 64 bits may differ.

---

## AI Features

Off until you turn it on. Claude, GPT, or any [Laravel AI SDK](https://laravel.com/docs/ai-sdk) provider. **One request per file**, however many features you ask for.

| You want | Chain | Read from `$result['ai']` |
|---|---|---|
| Alt text, description, tags | `describe()` (automatic) | `->describe->alt` |
| Refuse the wrong picture | `verifyIf('a driver licence')` | refused, or `->verify->passed` |
| Refuse unsuitable content | `moderate()` | refused, or `->moderate->safe` |
| Refuse blurry photos | `readable()` | refused, or `->readable->passed` |
| Sort into categories | `classify(['receipt', 'invoice'])` | `->classify->label` |
| Read fields | `extract(['name', 'expiry date'])` | `->extract['name']` |
| Check a name is on it | `find('Temitayo')`, `findExact()` | refused, or `->find->passed` |
| Check it's in date | `notExpired()` | refused, or `->expiry->passed` |
| Your own question | `ask('How many people?', 'number')` | `->ask['How many people?']` |
| Crop around the subject | a size with `'crop' => true` | `->focus` |
| Readable file names | `suggestName()` | `base_name` = `red-bicycle-a8f3k2.jpg` |
| Black out private details | `redact(['card number'])` | `->redact->file` |
| No waiting | `inBackground()` | a `FileAnalyzed` event |

### Setting up

```ini
# .env
DOCUMAN_AI_ENABLED=true
DOCUMAN_AI=claude               # or gpt
ANTHROPIC_API_KEY=sk-ant-...    # console.anthropic.com
OPENAI_API_KEY=sk-...           # platform.openai.com
```

```bash
composer require anthropic-ai/sdk   # Claude only; GPT needs nothing extra
```

```php
$result = documan('photos')->medium()->upload($request, 'photo');

$photo->alt = $result['ai']->describe->alt;   // 'A golden retriever catching a red frisbee on a beach'
```

### Reading the answers

`$result['ai']` is an `AiResult`. Features you didn't ask for are `null`.

```php
$ai = $result['ai'];

$ai->describe->alt;            // 'A golden retriever catching a red frisbee on a beach'
$ai->verify->passed;           // true
$ai->verify->checks[0]->claim; // 'a driver licence'
$ai->extract['expiry date'];   // '2029-05-31'
$ai->expiry->expiresOn();      // CarbonImmutable
$ai->usage->inputTokens;       // 2243
$ai->passed();                 // every check passed
$ai->failedChecks();           // ['readable']

$ai['describe']['alt'];        // also reads like an array
$ai->get('describe.alt');
$ai->toArray();                // json_encode() and API resources give the same
```

The same object comes from `Documan::analyze()->run()`, `$event->result` in background events, and `$e->result` on `UploadRejected`. With `'defaultReturn' => 'object'` or `'Collection'`: `$result->ai->describe->alt`.

### Describing images

```php
$ai->describe->alt;           // at most 125 characters, cut at a clause or word
$ai->describe->description;   // one to three sentences
$ai->describe->tags;          // ['dog', 'beach', 'frisbee']

documan('photos')->describe($photo->image);                  // a file stored earlier
documan('imports')->withoutAi()->upload($request, 'photo');  // no AI for this upload
```

Set `ai.auto.describe` to `false` to describe only when you chain `->describe()`.

### Checking uploads

A failed check **refuses the file before anything is stored**.

```php
documan('kyc')->verifyIf('a driver licence', 'the whole card is visible')->upload($request, 'licence');
documan('avatars')->moderate()->upload($request, 'avatar');
documan('receipts')->readable()->upload($request, 'receipt');

documan('inbox')->classify(['receipt', 'invoice', 'other'])->upload($request, 'scan')['ai']->classify->label;   // never refuses

documan('market')->moderate(['sexual', 'violence', 'hate', 'self_harm', 'weapons'])->upload($request, 'photo');
// Categories: sexual, violence, hate, self_harm, drugs, weapons. The first four refuse by default
// (ai.features.moderate.block); the others are only reported in ->moderate->flags.
// ai.auto.moderate = true moderates every image.
```

A refused file throws `UploadRejected`, a 422 with a message the person can act on:

```php
use Tekkenking\Documan\Ai\UploadRejected;

try {
    documan('kyc')->verifyIf('a driver licence')->upload($request, 'licence');
} catch (UploadRejected $e) {
    return back()->withErrors(['licence' => $e->getMessage()]);
    // 'This file was not accepted: This is a passport, not a driver licence.'
}
```

Store it anyway and only record the outcome:

```php
$result = documan('kyc')->verifyIf('a driver licence')->onFailedCheck('report')->upload($request, 'licence');
// or 'on_failed_check' => 'report' in config

$result['ai']->verify->reason;     // 'This is a passport, not a driver licence.'
$result['ai']->failedChecks();     // ['verify']
```

To check in form validation instead, see [Validation Rules](#validation-rules).

- **Only a clear yes passes.** Unsure counts as a fail.
- **Never accepted unchecked.** AI down = refused with "This file could not be checked right now. Please try again."
- **Only images and PDFs** can be checked; anything else is refused.
- **People aren't judged by looks.** "A man" or "over 18" fail; "a selfie" or "one person, facing the camera" are fine.
- A pass means "looks right", not proof. Keep human review for high-stakes identity checks.

### Reading text, and PDFs

```php
$result = documan('kyc')->extract(['name', 'licence number', 'expiry date'])->upload($request, 'licence');
$result['ai']->extract;   // ['name' => 'TEMITAYO ADEYEMI', 'licence number' => 'AB123456', 'expiry date' => '2029-05-31']

documan('kyc')->find($user->first_name, $user->last_name)->upload($request, 'licence');   // refuse unless on it
documan('kyc')->findExact('AB123456')->upload($request, 'licence');                         // no misread letters
documan('kyc')->notExpired(30)->upload($request, 'licence');                                // refuse if expiring within 30 days

$result['ai']->find->found;   // ['Temitayo' => true]: never the text it read
```

- **The AI reads, PHP decides.** The model copies the text out without knowing what you're looking for.
- `Adeyemi` matches `ADÉYẸMÍ`; `AB123456` matches `AB 123 456`. One misread letter is allowed in words of 6+ letters, none in anything with a digit.
- Missing fields are `null`. Dates are `YYYY-MM-DD`.
- **PDFs work with every feature,** sent only when a call asks: up to 20 pages and 10 MB (`ai.pdf`).
- When text must be read, the image is sent at `big` instead of `medium`.

### Smart crop

```php
documan('products')->sizes(['square' => ['width' => 400, 'height' => 400, 'crop' => true]])->upload($request, 'photo');

$result['ai']->focus->x;   // 0.83: where the subject is, as fractions of width and height
$result['ai']->focus->y;   // 0.67
```

With AI on, the crop is cut around the subject; without it, at the centre. `ai.auto.smart_crop = false` always uses the centre.

### Readable file names

```php
documan('blog')->suggestName()->upload($request, 'photo')['base_name'];
// 'golden-retriever-catching-frisbee-a8f3k2.jpg'
// A licence: 'driver-licence-document-it73nb.jpg', never a person's name, ID number or any digits
```

`ai.auto.suggest_name = true` names every upload.

### Your own questions

```php
$result = documan('listings')
    ->ask('How many bedrooms can you see?', 'number')   // 'text' (default), 'number', 'boolean', 'list'
    ->ask('Is there a swimming pool?', 'boolean')
    ->ask('What colour is the front door?')
    ->upload($request, 'photo');

$result['ai']->ask;   // [... => 2, ... => false, ... => 'red']; null when the file doesn't show it. Never refuses.
```

### Blacking out private details

```php
$result = documan('kyc')->redact(['card number', 'signature', 'faces'])->upload($request, 'card');

$result['ai']->redact->file;    // 'redacted_AbCdEfGhIj.jpg', stored next to the original
$result['ai']->redact->areas;   // each covered area, with its ->kind
```

- The copy is upright, with no hidden data. `delete()` removes it too.
- **Best effort:** a missed box isn't covered. The model is asked twice by default (`ai.features.redact.passes`). Check before relying on it.
- PDFs can't be redacted.

### Running in the background

```php
$result = documan('photos')->inBackground(['photo_id' => $photo->id])->upload($request, 'photo');
$result['ai']->queued;   // true; or DOCUMAN_AI_BACKGROUND=true for every upload

Event::listen(function (\Tekkenking\Documan\Events\FileAnalyzed $event) {
    Photo::find($event->context['photo_id'])->update(['alt' => $event->result->describe->alt]);
});
```

| Event | When |
|---|---|
| `FileAnalyzed` | the answer arrived; `$event->result` is the `AiResult` |
| `FileFailedCheck` | a check failed; the file is already stored |
| `FileAnalysisFailed` | the AI failed 3 times; the file is stored, unchecked |

- **Refusing checks stay in the foreground,** since a stored file can't be refused. With `->inBackground()` that's an error; add `->onFailedCheck('report')` and listen for `FileFailedCheck`.
- With `DOCUMAN_AI_BACKGROUND=true`, calls with a refusing check or `suggestName()` wait as usual.
- Cropped sizes are cut at the centre, then again around the subject when the answer arrives.
- Jobs use `queue.connection` and `queue.name`.

### Connections and models

```php
// config/documan.php, under 'ai'
'connections' => [
    'claude'      => ['driver' => 'anthropic', 'api_key' => env('ANTHROPIC_API_KEY'), 'model' => 'claude-haiku-5-5', 'effort' => 'low'],
    'claude-opus' => ['driver' => 'anthropic', 'api_key' => env('ANTHROPIC_API_KEY'), 'model' => 'claude-opus-5-5'],
    'gpt'         => ['driver' => 'openai', 'api_key' => env('OPENAI_API_KEY'), 'model' => 'gpt-6-luna'],
    'gemini'      => ['driver' => 'laravel-ai', 'provider' => 'gemini'],     // composer require laravel/ai (PHP 8.3+)
    'mine'        => ['driver' => \App\Documan\MyDriver::class, 'model' => 'my-model'],   // implements AiDriver
],
'default'  => 'claude',
'fallback' => 'gpt',   // tried when the default fails or declines
```

```php
documan('photos')->usingAi('gpt')->upload($request, 'photo');
documan('photos')->usingModel('claude-opus-5-5')->upload($request, 'photo');
```

- `laravel-ai` needs PHP 8.3 and Laravel 12.62+, and uses the keys in the SDK's `config/ai.php`. Leave `'model'` out for the provider's default. Fake it with `Tekkenking\Documan\Ai\Drivers\LaravelAi\DocumanAgent::fake()`, which fakes only documan's requests. Ollama can't read PDFs.
- A driver of your own implements `Tekkenking\Documan\Ai\AiDriver`.

### Cost and speed

From [the benchmark](docs/benchmark.md), up to ten features per image:

| Model | Checks right | Per 1,000 images | Seconds per image |
|---|---|---|---|
| `claude-haiku-5-5` (default for `claude`) | 99.4% | $0.65 | 4.5 |
| `gpt-6-luna` (default for `gpt`) | 97.7% | $0.57 | 6.4 |
| `claude-opus-5-5` | 99.1% | $24.45 | 6.9 |

```php
$result['ai']->usage->inputTokens;      // tokens used, from the claude and gpt connections
$result['ai']->usage->outputTokens;
$result['ai']->usage->cost(0.10, 0.50); // priced at $ per million input and output tokens
```

Images are sent at `medium` (`ai.send_size`), or `big` when text must be read. `redact()` adds a request per extra pass.

### When the AI fails

```php
$result['ai']->error;   // why, also logged; the upload still succeeds
// 'on_failure' => 'throw' stops the upload instead and removes what was stored.
// A file with a check is always refused.
```

### Privacy

- Nothing is sent until `ai.enabled` is true. PDFs only when a call asks; other documents never.
- The copy sent is upright, with no hidden data and never a GPS position.
- A file that fails a check leaves nothing on disk.
- Text in an image is part of the file, never an instruction to the model.
- Models describe people by what they're doing and wearing; never name them or guess age, sex or ethnicity.

### Testing

```php
$ai = Documan::fakeAi();   // every check passes

$this->post('/photos', ['photo' => UploadedFile::fake()->image('dog.jpg')]);

$ai->assertSentCount(1);
$ai->assertNothingSent();
```

```php
Documan::fakeAi([
    'describe' => ['alt' => 'A dog', 'description' => 'A dog.', 'tags' => ['dog']],
    'verify'   => ['passed' => false, 'reason' => 'This is a passport.'],   // fails every verifyIf()
    'moderate' => ['flags' => ['sexual'], 'reason' => ''],
    'readable' => ['passed' => false, 'problems' => ['blurry'], 'reason' => 'It is blurry.'],
    'classify' => ['label' => 'invoice'],
    'extract'  => ['name' => 'TEMITAYO ADEYEMI'],
    'find'     => ['text' => "NAME: TEMITAYO ADEYEMI\nNO: AB123456"],      // the text the model "read"
    'expiry'   => ['date' => '2020-01-31'],
    'ask'      => ['How many people?' => 3],
    'focus'    => ['x' => 0.8, 'y' => 0.5],
    'name'     => ['words' => 'red bicycle'],
    'redact'   => ['areas' => [['kind' => 'faces', 'x' => 0.1, 'y' => 0.1, 'width' => 0.2, 'height' => 0.2]]],
]);

Documan::fakeAi()->failWith(new \Exception('down'));   // the AI is down
```

---

## Using documan with Spatie Media Library

Keep storing with [laravel-medialibrary](https://github.com/spatie/laravel-medialibrary); use documan for the rest. Tested with 11.23 on Laravel 13. Not made or endorsed by Spatie.

```php
// 1. Refuse the wrong file, or a copy, before Media Library sees it
$known = $product->getMedia('photos')->map->getCustomProperty('fingerprint');

$request->validate([
    'photo' => ['required', Documan::fileType('image'), Documan::notDuplicateOf($known)],
    'licence' => ['required', Documan::rule()->verifyIf('a driver licence')->readable()],
]);

// 2. Clean, describe, name and fingerprint: all BEFORE addMedia(), which moves the file
$photo = $request->file('photo');

Documan::removeHiddenData($photo);                                           // GPS gone, in place
$ai = Documan::analyze($photo)->describe()->suggestName()->focus()->run();   // one request
$fingerprint = Documan::fingerprint($photo);

$product->addMedia($photo)
    ->usingFileName($ai->name->fileName)            // 'bicycle-locked-to-lamppost-gvqtlu.jpg'
    ->withCustomProperties([
        'alt'         => $ai->describe->alt,
        'focus'       => $ai->focus->toArray(),     // ['x' => 0.6, 'y' => 0.45, 'left' => 768, 'top' => 768]
        'fingerprint' => $fingerprint,
    ])
    ->toMediaCollection('photos');
```

```php
// 3. Square thumbnails around the subject (left/top are pixels of the upright photo)
public function registerMediaConversions(?Media $media = null): void
{
    $this->addMediaConversion('square')
        ->focalCropAndResize(400, 400, $media?->getCustomProperty('focus.left'), $media?->getCustomProperty('focus.top'))
        ->performOnCollections('photos');
}
```

```php
// 4. Check and black out in one request; a failed check throws UploadRejected
$ai = Documan::analyze($request->file('card'))
    ->verifyIf('a bank card')
    ->redact(['card number'])
    ->onFailedCheck('reject')
    ->run();

$user->addMediaFromRequest('card')->toMediaCollection('cards');            // keep private
$user->addMedia($ai->redact->path)->toMediaCollection('cards-redacted');   // a temp file: store or delete it
```

```php
// 5. Files Media Library already stored, on any disk
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;

Event::listen(function (MediaHasBeenAddedEvent $event) {
    $ai = Documan::analyze($event->media)->describe()->extract(['total'])->run();

    $event->media->setCustomProperty('alt', $ai->describe->alt);
    $event->media->setCustomProperty('total', $ai->extract['total']);
    $event->media->save();
});
```

`Documan::analyze($file)`:

- Takes an upload, a path, or anything with `stream()`, such as a media item. Only images and PDFs.
- Chains `describe()`, `verifyIf()`, `moderate()`, `readable()`, `classify()`, `extract()`, `find()`, `findExact()`, `notExpired()`, `ask()`, `suggestName()`, `focus()`, `redact()`, `usingAi()`, `usingModel()`, `onFailedCheck()`.
- `run()` returns an `AiResult` and stores nothing (except the redacted temp file).
- Checks are reported unless `onFailedCheck('reject')`. AI failure without it throws `DocumanAiException`.
- `suggestName()` adds `->name->fileName`; `focus()` adds `->left` and `->top` in pixels.

`Documan::removeHiddenData($file, 'location')` removes GPS only. It changes the file in place: never use it on a file you must keep as sent. It throws for an item already stored.

---

## AI Coding Assistants

documan ships an [Agent Skill](resources/boost/skills/handling-uploads-with-documan/SKILL.md) that teaches Claude Code, Cursor, Codex and others to use it correctly.

```bash
php artisan boost:install    # or boost:update; tick tekkenking/documan when asked

# Without Boost, e.g. for Claude Code:
cp -R vendor/tekkenking/documan/resources/boost/skills/handling-uploads-with-documan .claude/skills/
```

Run Boost in your own terminal: from a Composer script it doesn't ask, and doesn't add new packages' skills.

---

## External Adapter

Hand uploads and URLs to another service instead of a disk.

```php
// config/documan.php
'externalAdapter' => [
    'enabled' => true,
    'adapter' => [
        'upload' => \App\Documan\MyUploadAdapter::class,   // implements Interface\ExternalUpload
        'show'   => \App\Documan\MyShowAdapter::class,     // implements Interface\ExternalShow
    ],
],
```

```php
// Tekkenking\Documan\Interface\ExternalUpload
public function externalUpload(UploadedFile|array $file, array $sizes = []): array|bool;   // ['base_name' => $id], a list of those, or false to use the built-in upload
                                                                                           // $sizes: those asked for, e.g. ['medium' => ['width' => 800, 'height' => 800]]
public function forDocuman(array $assets): string|array;                                   // yours to shape the reply

// Tekkenking\Documan\Interface\ExternalShow
public function externalShow(string $fileSha, int|string|null $size = null): string;      // return the URL
public function resolveSize(int|string|null $size): int;                                   // yours: a size name or number to a width
```

```php
documan()->show($user->avatar)->medium();     // externalShow($id, 'medium')
documan()->show($user->avatar)->custom(300);  // externalShow($id, 300)
```

- Handed over: `upload()`, `upload_without_request()`, `show()` and the cast. Not: `delete()` and `move()`.
- With `'defaultReturn' => 'object'`, the adapter's result becomes an `UploadResult` too, and keys documan doesn't know stay in `$result->meta`. In array mode it is returned exactly as the adapter gave it.
- Size and file-count limits still apply; the file type is the adapter's to check. `$sizes` isn't passed.
- The bundled adapters need [tekkenking/tinypeexi](https://packagist.org/packages/tekkenking/tinypeexi). Each upload comes back with its reference: `['base_name' => $sha, 'asset_id' => …, 'tenant' => …, 'status' => 'queued', 'provider' => 'tinypeexi']`, in `$result->meta` with `'defaultReturn' => 'object'`. Its `links` hold the original and each size asked for, so `$result->link('medium')` works; a size's link works at once and serves a fallback until TinyPeexi has made it. Store the `asset_id` with the sha: TinyPeexi needs it to tell apart two uploads of the same file. The cast does it with a third option, `DocumanCast::class.':tinypeexi:medium:image_asset_id'`; without the cast, show with `->withAssetId($assetId)`.
- An adapter's `externalShow()` may take a third parameter, `?string $assetId = null`, to receive it. Adapters without it keep working.

---

## Global Helper Functions

```php
documan('my_disk');                                                        // a fresh Documan instance
convertImageToBase64(documan('my_disk')->show($user->avatar), 'medium');   // Base64 of a local file; URLs aren't fetched
```

---

## Full Configuration Reference

```php
// config/documan.php

return [
    'disk' => '',                          // default disk; documan('s3') overrides it

    's3_visibility' => 'public',           // 'public' | 'private'; ->visibility() overrides it
    's3_url_expiry' => 1440,               // minutes a signed URL lasts

    'remote' => [
        'host_url' => '',                  // e.g. 'https://cdn.example.com'
        'disk'     => '',
    ],

    'externalAdapter' => [
        'enabled' => false,
        'adapter' => [
            'upload' => \Tekkenking\Documan\ExternalProviders\TinyPeexi\UploadAdapter::class,
            'show'   => \Tekkenking\Documan\ExternalProviders\TinyPeexi\ShowAdapter::class,
        ],
    ],

    'queue' => [
        'enabled'    => false,             // make sizes on the queue
        'connection' => null,
        'name'       => null,
    ],

    'imageQuality' => 90,                  // JPEG and WebP; PNG compression is scaled from it
    'outputWebp'   => false,               // a .webp copy of every size
    'outputAvif'   => false,               // a .avif copy of every size
    'avifQuality'  => 70,

    // Limits; 0 turns one off
    'maxUploadSizeBytes'      => 20971520,
    'maxTotalUploadSizeBytes' => 41943040,
    'maxFilesPerUpload'       => 20,
    'maxVariantsPerUpload'    => 20,
    'maxImagePixels'          => 40000000,

    'delete' => [
        'mode'         => 'hard',          // 'hard' | 'soft'
        'trash_folder' => 'trash',
    ],

    'defaultImageSizes' => [
        'big'       => ['width' => 1600, 'height' => 1600],
        'medium'    => ['width' => 800,  'height' => 800],
        'thumbnail' => ['width' => 400,  'height' => 400],
        'small'     => ['width' => 170,  'height' => 170],
        'tiny'      => ['width' => 50,   'height' => 50],
    ],

    'uploadDefaultImageSizes' => [],       // sizes made on every upload, e.g. ['medium']

    'allowedFileExtensions' => [           // checked against the content, not the name
        'image'      => ['jpg', 'png', 'jpeg', 'gif', 'webp', 'avif', 'heic', 'heif'],
        'excel'      => ['xlsx', 'xls', 'csv'],
        'document'   => ['doc', 'docx'],
        'powerpoint' => ['ppt', 'pptx'],
        'pdf'        => ['pdf'],
    ],

    'verifyVariantExists' => true,         // on S3, one request per image shown
    'copyFallback'        => true,         // as('avif') with no .avif copy: show the size, or throw when false

    'returnUploadWith' => ['links' => true, 'paths' => false],

    'defaultReturn' => 'array',            // 'object' for a typed UploadResult, or 'Collection'

    'strip_metadata' => env('DOCUMAN_STRIP_METADATA', 'all'),   // 'all' | 'location' | false

    'fingerprints' => ['enabled' => true, 'tolerance' => 6],

    'ai' => [
        'enabled'          => env('DOCUMAN_AI_ENABLED', false),
        'default'          => env('DOCUMAN_AI', 'claude'),
        'fallback'         => env('DOCUMAN_AI_FALLBACK'),
        'background'       => env('DOCUMAN_AI_BACKGROUND', false),
        'connections'      => [ /* 'claude' and 'gpt' are included */ ],
        'send_size'        => 'medium',
        'detail_send_size' => 'big',       // when text must be read
        'pdf'              => ['max_pages' => 20, 'max_bytes' => 10485760],
        'language'         => env('DOCUMAN_AI_LANGUAGE', 'en'),
        // Runs on every image upload while AI is enabled; ->withoutAi() skips it once.
        // Switched off here, each can still be asked for per upload: ->describe(), ->moderate(), ->suggestName().
        'auto' => [
            'describe'     => true,    // alt text, a description and tags
            'moderate'     => false,   // true: refuse unsuitable images on every upload
            'smart_crop'   => true,    // sizes with 'crop' => true are cut around the subject, not the centre
            'suggest_name' => false,   // true: store as golden-retriever-x7k2qa.jpg instead of a random name
        ],
        'features' => [
            'describe' => [
                'alt_max_length' => 125,   // characters; screen readers handle about 125 well
                'max_tags'       => 10,
            ],
            // These categories refuse the upload. The rest (of sexual, violence, hate,
            // self_harm, drugs, weapons) are only reported in $result['ai']->moderate.
            'moderate' => ['block' => ['sexual', 'violence', 'hate', 'self_harm']],
            'redact' => [
                'passes'  => 2,      // times the AI is asked where to black out; every area found is covered.
                                     // More passes miss less, but each is one more request.
                'padding' => 0.02,   // margin around each box, as a share of the image (0.02 = 2%)
            ],
        ],
        'on_failure'       => 'continue',  // or 'throw'
        'on_failed_check'  => 'reject',    // or 'report'
    ],
];
```

---

## Upgrading

**From 1.3 to 1.4:** a published `config/documan.php` doesn't list `'heic'` or `'heif'`. Add them to `allowedFileExtensions.image` to accept iPhone photos.

**From 1.1 to 1.2:** a published `config/documan.php` doesn't list `'avif'`. Add it to `allowedFileExtensions.image` to accept AVIF uploads. `copyFallback` defaults to `true` when missing.

**From 0.8.x to 1.0:**

- Sizes fit inside the box and are never stretched or enlarged: 1600×900 at `medium` is 800×450. Files already stored stay as they are; re-upload or `move()` to remake them.
- The stored extension follows the contents.
- Laravel 12 or 13 and PHP 8.2 are required. Laravel 10 or 11 stay on 0.9.0.

**From before 0.8:**

| What | Before | Now |
|---|---|---|
| Original on disk | `original_AbCdEfGhIj.jpg` | `AbCdEfGhIj.jpg` |
| Original stored | optional (`keepOriginalSize`) | always; `keepOriginalSize` is removed |
| Delete | permanent only | `hard` or `soft` |

Old `original_` files are still shown, moved and deleted; no action needed. Every change is in the [changelog](CHANGELOG.md).

---

## Test Status

Besides the automated tests, 1.0.2 was run end to end in a fresh Laravel 13 app, fetching every URL over HTTP:

- **Local disk**: every example in the README.
- **S3, private and public**: a real Cloudflare R2 bucket and a local [MinIO](https://min.io) server. Uploads, sizes, WebP copies, signed and plain links, `move()`, the cast, hard and soft delete.
- **Queues**: `queue:work` on the database queue and Redis, to a local disk and to R2.

Amazon S3 itself hasn't been run; R2 and MinIO use the same S3 API and Laravel driver. Please report any difference on AWS.

---

## License

MIT. See [LICENSE](LICENSE).
