# Changelog

All notable changes to `tekkenking/documan` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.4.0] - 2026-12-07

iPhone photos, typed upload results with `link()` and `copies()`, storing images in another format, and TinyPeexi asset ids from upload to display.

### Added

- **iPhone photos (HEIC).** HEIC and HEIF uploads are accepted and stored as JPEG, turned upright, since browsers can't show HEIC. Their GPS position is removed like any JPEG's. A HEIC is checked against `maxImagePixels` before it is decoded. Converting needs Imagick with HEIC support: where it is missing, `Documan::fileType('image')` refuses a HEIC with a message asking for a JPEG or PNG, and an upload is refused with the reason. `'heic'` and `'heif'` are in the default `allowedFileExtensions.image`.
- **HEIC in `Documan::removeHiddenData()`.** A HEIC kept as it is, for Spatie Media Library or another package, has its GPS position removed in place, like an AVIF.
- **Typed upload results.** With `'defaultReturn' => 'object'`, `upload()` and `move()` return an `UploadResult` for each file: `->baseName`, `->fileType`, `->variations`, `->link('medium')`, `->fingerprint`, `->ai`. It still reads like the array (`$result['base_name']`) and is read-only. Several files give a list of them. `'array'` stays the default in 1.x.
  - `->link('medium', 'avif')` gives that version of a size, and `->link('medium', ['avif', 'webp'])` the first that was made. With none, `copyFallback` decides: the size's own link, or a `DocumanException`.
  - `->copies()` lists every stored version (the original, each size, and their WebP and AVIF copies) to loop over, with `hasFormat()`, `hasFormats()`, `hasSize()`, `hasSizes()`, and the filters `size()` and `format()`.
  - `->meta` keeps every key documan doesn't know, such as an external adapter's. An adapter's result is typed too in this mode; in array mode it is returned as the adapter gave it.
- **Store images in another format with `as()` before an upload:** `documan()->as('webp')->medium()->upload(...)` stores the original and every size as jpg, png, webp or avif. The GPS position is still removed; documents are stored as they are. A format that can't be stored is refused before anything is written.
- **`as()` takes a list when showing:** `->show($file)->as(['avif', 'webp'])->medium` shows the first that exists.
- **The TinyPeexi adapter keeps the upload's reference.** Besides `base_name` (the sha), each upload gives `asset_id`, `tenant`, `status` and `provider`, in `$result->meta` with `'defaultReturn' => 'object'`. Its `links` hold the original and each size asked for, as `show()` gives them, so `$result->link('medium')` works. It still works with TinyPeexi 1.x, which gives only the sha.
- **An external adapter is told which sizes were asked for:** `externalUpload($file, $sizes)` receives them, such as `['medium' => ['width' => 800, 'height' => 800]]`.
- **Asset ids for external adapters.** The cast's third option names a column for each upload's asset id (`DocumanCast::class.':tinypeexi:medium:image_asset_id'`). An upload fills it, showing passes it to the adapter, and setting another file name by hand clears it. Without the cast, `->show($sha)->withAssetId($id)`. An adapter's `externalShow()` may take it as a third parameter; adapters without it keep working.
- **Copy links in the upload result.** With `outputWebp` or `outputAvif` on, `$result['copies']` gives each size's copy names and `$result['copy_links']` their links, signed for private files. A copy the server's image engine can't write is left out. The result is unchanged when no copies are made.

### Changed

- **`localPath()` follows `as()`:** `$doc->as('avif')->localPath('medium')` gives the copy's path, falling back like `as()` does.
- **A published `config/documan.php` doesn't list `'heic'` or `'heif'`.** Add them to `allowedFileExtensions.image` to accept iPhone photos.

### Fixed

- **`original()` through the TinyPeexi adapter** gave a `w0.webp` URL that doesn't exist. It now gives the original file's URL.

## [1.3.0] - 2026-12-06

`Documan::fileType()` now agrees with `upload()`, and the allowed file types can be set at run time.

### Added

- **`extensions()` sets the allowed types at run time,** in place of the config's `allowedFileExtensions`, on the file-type rule (`Documan::fileType('image')->extensions('jpg', 'png', 'avif')`) and on an upload (`documan()->extensions('jpg', 'png', 'avif')->upload(...)`). The file's content must still match. A type documan can't recognise by content, such as `zip`, throws a `DocumanException` that points to `addExtension()`.

### Fixed

- **`Documan::fileType()` follows `allowedFileExtensions`.** It had its own list of types, so it could pass a file that `upload()` then refused: with a config published before 1.2, an AVIF passed the rule and the upload answered with a plain-text 422 instead of a form error. It now passes only the types in the config, and `fileType()` with no kind named allows only the kinds the config lists. With no `allowedFileExtensions` in the config, every type documan supports is allowed, as before.

## [1.2.0] - 2026-12-06

AVIF throughout, links to WebP and AVIF copies that work for private files, and every validation rule from `Documan::`.

### Added

- **AVIF copies.** `outputAvif` saves a `.avif` copy next to every resized image, like `outputWebp` does for WebP. `avifQuality` (70 by default) sets its quality: AVIF at 70 looks like a JPEG at 90 at about half the size. On a server whose Imagick or GD can't write AVIF, the copy is skipped and a warning is logged. `delete()` and a failed upload remove the copies, and `move()` makes them again on the new disk.
- **AVIF uploads.** AVIF photos are accepted like JPEG, PNG and WebP: `'avif'` is in `allowedFileExtensions.image`, `Documan::fileType('image')` allows them, and their sizes are stored as AVIF at `avifQuality`. Their GPS position and other hidden data are removed in place like other images, and an AVIF whose hidden data can't be found is refused rather than stored with it. On a server whose Imagick or GD can't read AVIF, an upload that asks for sizes is refused with the reason, not the engine's own error.
- **`as()` for links to a copy.** `->show($file)->as('avif')->medium` gives the medium size's `.avif` copy, signed for its own name when the file is private, so private files can use their WebP and AVIF copies. `copyFallback` (on by default) shows the size itself when there is no copy in that format; turned off, a missing copy throws a `DocumanException`.
- **`Documan::fileType()`.** The file-type rule from `Documan::`, like the others: `Documan::fileType('image')`, `Documan::fileType('pdf', 'document')`. `new DocumanFile(...)` still works.
- **Duplicate check in the AI rule.** `Documan::rule()->notDuplicateOf($known)` refuses an image uploaded before. It runs before the AI checks, so a copy costs no request, and works on its own with AI off.

### Changed

- **A published `config/documan.php` doesn't list `'avif'`.** Add it to `allowedFileExtensions.image` to accept AVIF uploads. `copyFallback` is on when the key is missing.
- The README is shorter and leads with code: about 1,000 lines, down from 1,423, with every method and setting still in it. All validation rules are in one Validation Rules section, and every AI setting in the configuration reference is explained.

## [1.1.0] - 2026-12-06

Photo privacy and duplicate detection for every image upload, and optional AI features that check, describe, read and black out files, for documan's own uploads and for files Spatie Media Library or another package stores. Nothing changes until you turn AI on.

### Added

- **Photo privacy.** The GPS position and other hidden data are removed from images before they are stored, from the original and every size. The pixels are never re-encoded. `strip_metadata` chooses `'all'` (the new default), `'location'` (GPS only) or `false`; `->stripMetadata()` and `->keepMetadata()` set it for one upload. JPEG (including the extra images iPhones embed), PNG and WebP are cleaned.
- **AI image descriptions.** With `ai.enabled` on, every image upload gets alt text, a description and tags in `$result['ai']`. Works with Claude (through Anthropic's SDK) and GPT (through OpenAI's Responses API), or a driver of your own, with named connections, a fallback connection, and per-call `->usingAi()`, `->usingModel()` and `->withoutAi()`. `->describe($baseName)` describes a stored file. Alt text that runs over is cut at the end of a clause or a word. `Documan::fakeAi()` replaces the provider in tests.
- **AI image checks.** `->verifyIf('a driver licence')`, `->moderate()` and `->readable()` refuse an image that fails, before anything is stored, with an `UploadRejected` exception (a 422 with a reason the uploader can read). `->classify([...])` picks a label. All of them and `describe()` share one request. `Documan::rule()` runs the same checks as a validation rule. `ai.on_failed_check` (or `->onFailedCheck('report')`) stores the image and records the outcome instead; `ai.auto.moderate` moderates every image upload. When the AI can't be reached, an image with checks is refused rather than accepted unchecked.
- **Reading text and PDFs.** `->extract(['name', 'expiry date'])` reads fields off an image or PDF. `->find('Temitayo')` and `->findExact()` refuse a file without that text, and `->notExpired()` one whose expiry date has passed. The model only copies the text out, without being told what is looked for; PHP does the matching, ignoring capitals, accents and spacing. The result never holds the text `find()` read. PDFs are sent to Claude or GPT as they are, when a call asks for an AI feature, up to `ai.pdf.max_pages` and `ai.pdf.max_bytes`.
- **Duplicate detection, with no AI.** Every image upload gets a `fingerprint` that survives resizing and re-saving. `->rejectDuplicateOf($fingerprints)` refuses a copy before it is stored, and `Documan::isDuplicate($a, $b)` compares two. Set with `fingerprints.enabled` and `fingerprints.tolerance`.
- **Cropped sizes and smart crop.** A size with `'crop' => true` fills its box, cutting off what doesn't fit, instead of shrinking to fit inside it. While AI is on, the crop is cut around the picture's subject, and the point is returned as `$result['ai']->focus`. Without AI, it is centred.
- **Readable file names.** `->suggestName()` stores files as `golden-retriever-catching-frisbee-a8f3k2.jpg`. Personal details and digits are kept out of names.
- **Your own questions.** `->ask('How many people?', 'number')` answers as text, a number, yes or no, or a list, with `null` for what the file doesn't show.
- **Blacked-out copies.** `->redact(['card number', 'faces'])` also stores `redacted_{base_name}`, upright, with no hidden data and every area found covered. The model is asked twice by default, and `delete()` removes the copy too.
- **AI in the background.** `->inBackground($context)`, or `ai.background`, stores the upload straight away and asks the AI on the queue. The answer arrives as a `FileAnalyzed` event, followed by `FileFailedCheck` for a failed check, or `FileAnalysisFailed` when every try fails. Checks that refuse uploads still run in the foreground.
- **The `laravel-ai` driver.** Use any provider the Laravel AI SDK supports, such as Gemini or a local Ollama model (`composer require laravel/ai`, PHP 8.3+). Fake it in tests with `DocumanAgent::fake()`.
- **A benchmark** of the AI features on 50 images with Claude Haiku, Claude Opus and GPT-6 Luna, in `docs/benchmark.md`, with the answer key and every raw answer.
- **Works with Spatie Media Library and other upload packages.** `Documan::analyze($file)` runs any AI feature on an upload, a path or a Media Library item, in one request, without storing anything: `->describe()->extract([...])->run()`. Checks are reported, or refuse the file with `->onFailedCheck('reject')`. `suggestName()` gives a whole file name, `focus()` the point to crop around in pixels, and `redact()` a blacked-out copy at a local path. `Documan::removeHiddenData($file)` removes the GPS position before another package stores a photo, `Documan::fingerprint($file)` fingerprints any image, and `Documan::notDuplicateOf($fingerprints)` is a validation rule. Tested with laravel-medialibrary 11.23.
- **An Agent Skill for AI coding assistants,** `handling-uploads-with-documan`, in `resources/boost/skills`. `php artisan boost:install` or `boost:update` offers it; without Boost, copy it into your assistant's skills folder.
- **Token usage.** `$result['ai']->usage` shows the input and output tokens each request used, from the Claude and GPT connections, and `->cost($inputPrice, $outputPrice)` prices them.
- **Typed AI results.** `$result['ai']` is an `AiResult` object with a typed property for each feature, such as `->describe->alt`, `->verify->passed` and `->expiry->expiresOn()`, so editors complete them and PHPStan checks them. It still reads like an array (`['describe']['alt']`), has `get('describe.alt')`, `toArray()`, `passed()` and `failedChecks()`, and is what `Documan::analyze()->run()`, the background events and `UploadRejected` carry. With `'defaultReturn' => 'Collection'`, `$result->ai` gives it for a one-file upload.

### Changed

- **A config published before 1.1 now removes the GPS position from new image uploads** (`'location'` mode). Set `'strip_metadata' => false` to keep storing images exactly as uploaded.

## [1.0.3] - 2026-11-14

The external adapter had no tests. It now has eleven, and was run against the bundled TinyPeexi adapters on 0.8.2 and on this release: every URL 0.8.2 produced is unchanged.

### Fixed

- **`show($id)->custom(300)` gave an external show adapter the string `'300'`.** Up to 0.8.2 it was the integer `300`, and since 0.9.0 an adapter checking `is_int($size)` saw a name instead of a width. It is an integer again.
- `show($id)->big(['width' => 10, 'height' => 10])` raised "Array to string conversion". Dimensions mean nothing when showing a file and are now ignored.

### Changed

- README: the External Adapter section lists all four interface methods, what each is given, and what is and is not handed to an adapter.
- README: the Test Status section now records a run against a real Cloudflare R2 bucket, for private and for public files.
- README: the config reference lists `webp` as an allowed image type, as the shipped config does, and the External Adapter section names the two interfaces with their real signatures.

## [1.0.2] - 2026-11-14

### Fixed

- **`upload()` returned links that did not work for a private file on a remote disk.** They were the plain URLs, which the storage provider refuses. They are now signed, as the URLs from `show()` are, and last `s3_url_expiry` minutes. Links for public files and for local disks are unchanged.

### Added

- A "Test Status" section in the README. This release was run against a local MinIO server and with real queue workers on the database queue and on Redis. It has not been run against Amazon S3 itself.

## [1.0.1] - 2026-11-14

Documentation only. Every README example was run against a fresh install of 1.0.0 first; all of them work.

### Changed

- The README said to build a temporary URL yourself for a private file. `show()` already returns a signed one, lasting `s3_url_expiry` minutes; the README now says so and lists that setting.
- "Remote Disk" is now "Serving Through a CDN" and "Using Remote Disks" is "Storing on S3 and S3-Compatible Disks", since the first is about URLs and the second about storage.
- What `upload()` returns is shown as its own block instead of a comment inside the controller example.
- Added an "Upgrading to 1.0" section, a tests badge and a link to this changelog.
- Removed a repeated paragraph on upload limits and an install note that mentioned Laravel 5.5.
- Noted that `upload()` reports an added file type as `others` while `getType()` reports `other`.

## [1.0.0] - 2026-11-14

First stable release. The code is 0.9.0's; this release sets the supported versions.

### Changed

- **Laravel 10 and 11 are no longer supported.** Both are out of security support. Applications on them stay on 0.9.0, which Composer selects for them automatically.
- The minimum PHP version is 8.2, which Laravel 12 requires.

### Added

- A test that a model's cast attribute gives a size as a property, `$user->avatar->medium`, and as a method.

## [0.9.0] - 2026-11-14

An audit of 0.8.2 found that the documented usage did not work. Every item below was reproduced first and is now covered by a test.

### Fixed

- **`documan('my_disk')` ignored the disk it was given.** With the shipped config the disk stayed unset and every upload threw; with a disk in the config, that one was used instead. The disk passed in now wins, and the configured one is the fallback.
- **`show($file)->small()`, `->medium()` and `->thumbnail()` returned nothing.** They were treated as upload size selectors. After `show()` they now fetch the variant, as `->big()` and `->tiny()` did.
- **`echo $user->avatar->medium()` was a fatal error.** A shown file now prints as its URL.
- **A second size asked of the same object came back as the first.** `$doc->medium` then `$doc->small` both gave the medium URL.
- **The original could not be shown.** `->original` and `->original()` now return it.
- **The `Documan` facade alias pointed at a class that does not exist.**
- **`defaultReturn => 'Collection'` threw a `TypeError` on a single-file upload.**
- **`addExtension()` had no effect.** Types added with it are now accepted, matched on the file's extension. Extensions a web server may run are refused.
- **Images were distorted on servers without Imagick.** GD stretched every image to the exact box, so a 1600×900 photo at `medium` came out 800×800, and small images were enlarged. Both engines now fit the image inside the box, keep its shape and never enlarge it.
- **Phone photos came out sideways with GD.** The EXIF rotation is now applied (needs `ext-exif`).
- **`delete()` left the `.webp` copies and the `custom` size on the disk.**
- **A failed upload left files behind.** Everything the call had stored is removed before the exception is thrown.
- **A model with a Documan cast serialised to an empty object.** In `toArray()` and `toJson()` the attribute is now the stored file name.
- **Showing a file on a local disk with no `url` in its config threw.** Upload links now fall back to the disk's own URL too, where they used to be `null`.
- **A file was stored under the extension it was sent with**, so a PNG named `photo.jpg` was stored as `.jpg`. The extension now follows the contents, and must be one the config allows for that type.

### Added

- `verifyVariantExists` config key. Set it to `false` to skip the per-image existence check on remote disks.
- `uploadDefaultImageSizes` config key, the correct spelling of `uploadDefaulImageSizes`. The old key is still read.
- CI on PHP 8.2 to 8.4 against Laravel 12 and 13, on both image engines, and PHPStan at level 5.

### Changed

- Image variants made with GD have different dimensions than before, because they are no longer stretched. Variants already stored are not touched.
- With Imagick, a tall narrow image is now limited by the box's height as well as its width.
- `upload()` and `upload_without_request()` declare `array|DocumanCollections|DocumanSingle` as their return type.
- `ext-fileinfo` is declared as a requirement. It was always needed.
- Laravel 10 and 11 remain installable but are no longer tested: both are out of security support.

## [0.8.0] to [0.8.2] - 2026-10-08

### Security

- Reject path segments in stored file names and custom size names; return Documan exception messages as plain text.
- Add configurable upload, batch, variant, and image-pixel limits; stream file contents and close streams promptly.
- Bound image dimensions before image decoding and restrict local storage directory creation to owner-writable permissions.

### Fixed

- Repair `move()` to stream files from local or remote disks through the upload pipeline.
- Allow deletion of runtime-defined variants when their size names are supplied.
- Support WebP uploads in the GD resize path and avoid fetching remote URLs in the Base64 helper.

## [0.7.0] - 2026-08-05

### Added

- New `s3_visibility` config key (`public` | `private`) for files uploaded to cloud disks such as S3.
- Runtime `->visibility('public'|'private')` chainable method to override visibility per upload.
- `DocumanCast::set()` now accepts direct `Illuminate\Http\UploadedFile` instances and arrays of `UploadedFile`.
- Centralized helper functions for MIME-group and safe-extension lookups: `documan_mime_group()` and `documan_safe_extension_from_mime()`.
- Recursive `stdClass` conversion helper: `documan_recursive_to_object()`.
- Tests for recursive `stdClass` casting, `DocumanCast` direct `UploadedFile` handling, missing-file delete behavior, and invalid-watermark failure path.

### Changed

- **Image resize pipeline**
  - Invalid PNG watermarks now fail with a clear `DocumanException` instead of emitting warnings and cascading into `imagesx`/`imagesy` errors.
  - Synchronous image variants now reuse a single local source path instead of re-reading the original input for each resize.
  - Stored source files are streamed to a temp file via `readStream()` before resizing, avoiding full in-memory downloads from cloud adapters.
  - Resized outputs and optional `.webp` variants are written from temp files / live image resources instead of materializing the resized blob and re-decoding it for WebP conversion.
- **Storage API efficiency**
  - Removed the preflight `exists()` call in `Documan::delete()`.
  - `delete()` / `move()` are now attempted directly and tolerate missing files, which reduces cloud-disk API calls per candidate.
- **Casting and object conversion**
  - Replaced JSON encode/decode object casting in `DocumanBase::set()` with a lightweight recursive `stdClass` conversion while preserving the public `files` / `filesArr` contract.
  - Tightened `DocumanCast::set()` so `request()->hasFile(...)` is only used when the input is actually a request key; direct `UploadedFile` values and stored filename strings now follow separate paths.
- **Shared MIME/extension normalization**
  - Centralized MIME-group and safe-extension lookup in `DocumanHelpers` so upload/resize flows use one mapping source.
- README updated with S3/cloud visibility documentation and config example.

### Fixed

- `Documan::delete('missing.jpg')` no longer fails when any candidate file is already absent.

## [0.6.1] - 2025-04-23

### Fixed

- Critical bug fix: omission of documan helper file from composer autoload.

## [0.6.0] - 2025-04-22

### Changed

- Minimum PHP support raised to 8.2.
- Dropped `intervention/image` dependency.

### Added

- New `ImageResizer` class.
- EXIF preservation support on Imagick driver.
- Fallback to GD when Imagick is missing.
- Store original images directly through Laravel without routing through the manipulation class.

[Unreleased]: https://github.com/tekkenking/documan/compare/0.7.0...HEAD
[0.7.0]: https://github.com/tekkenking/documan/compare/0.6.1...0.7.0
[0.6.1]: https://github.com/tekkenking/documan/compare/0.6.0...0.6.1
[0.6.0]: https://github.com/tekkenking/documan/compare/0.5.2...0.6.0
