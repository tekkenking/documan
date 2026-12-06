---
name: handling-uploads-with-documan
description: Stores, resizes, shows and deletes uploaded files in a Laravel application with the documan package (tekkenking/documan), or works alongside Spatie Media Library, and uses its optional AI features to describe images, refuse the wrong file (verifyIf, moderate, readable, find, notExpired), read text off images and PDFs (extract, ask), crop around the subject, name files, black out private details, and spot duplicate images. Use when adding or changing file or image uploads, avatars, KYC or ID document uploads, receipts, image sizes or thumbnails, alt text, upload validation, documan configuration or `.env` values, or tests that involve any of these.
---

# Handling Uploads with documan

## 1. Read the Installed README First

This skill covers the patterns and the traps. The README is the full reference for the version this application has installed: every method, every config key, and the current limits. Read it before writing code:

```
vendor/tekkenking/documan/README.md
```

Never guess documan methods. If a method is not in that README, it doesn't exist in this version.

## 2. The Basics

```php
$result = documan('photos')->medium()->thumbnail()->upload($request, 'photo');

$photo->image = $result['base_name'];   // store this, never a URL
```

- `documan('disk')` takes a disk name from `config/filesystems.php`. Local, S3 and S3-compatible disks all work the same way.
- **Store `base_name`, never `links`.** Build URLs when showing: `documan('photos')->show($photo->image)->medium()`. On a private disk, links are signed and expire (`s3_url_expiry`, one day by default).
- **iPhone photos (HEIC) are accepted and stored as JPEG** when the server's Imagick can read HEIC; where it can't, `Documan::fileType('image')` refuses them with a message asking for a JPEG. Don't convert HEIC yourself.
- **Right after an upload, copy links are in the result:** `$result['copy_links']['medium']['avif']` (names in `$result['copies']`), present only when `outputWebp` / `outputAvif` is on.
- **Check `defaultReturn` in `config/documan.php` before reading a result.** `'array'` (the default): `$result['base_name']`. `'object'`: a typed `UploadResult` with `->baseName`, `->link('medium')`, `->link('medium', 'avif')` (falls back to the size), `->copies()` (every stored version, with `hasFormat()` / `hasSize()`), `->meta`, `->ai`, which also reads like the array. Several files give a list of results.
- **With the TinyPeexi adapter, keep the asset id:** add a nullable `image_asset_id` column and cast with `DocumanCast::class.':tinypeexi:medium:image_asset_id'`, or show with `documan()->show($sha)->withAssetId($id)`. Without it, two uploads of the same file break each other's thumbnails.
- **To store every upload in one format, put `->as('webp')` before the upload** (jpg, png, webp or avif). Don't convert images yourself. Avoid `'png'` for photos: the files get much bigger.
- **Link to a WebP or AVIF copy with `as()`**, never by editing a link's extension: `->show($photo->image)->as('avif')->medium` (a signed link stops working when its name is changed). The copies exist only with `outputWebp` / `outputAvif` on; without one, `as()` gives the size itself.
- Sizes are boxes the image fits **inside**, never enlarged. Add `'crop' => true` to fill the box instead: `->sizes(['square' => ['width' => 400, 'height' => 400, 'crop' => true]])`.
- `upload_without_request($file)` takes an `UploadedFile` directly (jobs, tests, imports).
- `delete($baseName)` removes the original and every size. Pass custom size names too: `delete($name, ['square'])`.
- Validate the type first with `Documan::fileType('image')` (kinds: `image`, `pdf`, `document`, `excel`, `powerpoint`; several allowed, none means all). It judges the content, not the name, and passes only types in `allowedFileExtensions`. To allow other types for one form, put the same list on the rule and the upload: `Documan::fileType('image')->extensions('jpg', 'png', 'avif')` and `documan()->extensions('jpg', 'png', 'avif')->upload(...)`. `new \Tekkenking\Documan\Rules\DocumanFile('image')` is the same rule.
- Every validation rule comes from `Documan::`: `fileType()`, `notDuplicateOf()` and `rule()`. The README's Validation Rules section lists them all.
- A failed upload removes everything that call stored, so don't clean up after it yourself.
- `addExtension(['zip'])` matches on the extension the uploader chose. Add only types you'd store from that user, and never serve them from a path that runs code.

Two features need no AI and cost nothing:

- **Hidden photo data** (GPS position, camera details) is removed before storing, by default (`strip_metadata` `'all'`). Use `->keepMetadata()` only when the user asks to keep it, such as for a photo archive.
- **Duplicate images**: every image result has a `fingerprint`. Store it with the record, and refuse a repeat with `->rejectDuplicateOf($knownFingerprints)` on the upload, or in validation with `Documan::notDuplicateOf($known)` or `Documan::rule()->notDuplicateOf($known)`. `Documan::fingerprint($file)` gives one without storing anything. It misses cropped or edited copies.

## 3. Turning On AI

AI is off until `DOCUMAN_AI_ENABLED=true`. Add to `.env` and `.env.example`, with secrets empty in `.env.example`:

```ini
DOCUMAN_AI_ENABLED=true
DOCUMAN_AI=claude            # or gpt
ANTHROPIC_API_KEY=
OPENAI_API_KEY=
```

- Claude needs `composer require anthropic-ai/sdk`. GPT needs nothing extra. Other providers go through `laravel/ai` with a `'driver' => 'laravel-ai'` connection.
- **One upload is one request**, however many AI features are chained, so chain them on one call instead of uploading twice.
- Defaults: `claude-haiku-5-5` for `claude`, `gpt-6-luna` for `gpt`. The README links a benchmark with accuracy, speed and cost per model. For one high-stakes call, use `->usingModel('claude-opus-5-5')`; don't change the app's default for it.
- Chaining an AI method such as `verifyIf()` or `extract()` while AI is off throws a `DocumanException`. `->withoutAi()` skips AI for one upload.
- With AI on, every image gets alt text in `$result['ai']->describe->alt`. Save it, and use it as the `alt` attribute when showing the image.
- `$result['ai']` is a typed `AiResult`: use properties (`->verify->passed`, `->classify->label`, `->usage->inputTokens`). Features not asked for are `null`. Fields named in `extract()` and questions in `ask()` are array keys: `->extract['expiry date']`. Array syntax still works but gives no autocompletion, so prefer properties in new code.

## 4. Checks That Refuse Uploads

```php
documan('kyc')
    ->verifyIf('a driver licence', 'the whole card is visible')
    ->readable()
    ->find($user->first_name, $user->last_name)
    ->notExpired(30)
    ->upload($request, 'licence');
```

- A failed check throws `Tekkenking\Documan\Ai\UploadRejected` **before anything is stored**. It renders as a 422 with a message the uploader can act on. To show it on the form field, catch it and `return back()->withErrors(['licence' => $e->getMessage()])`.
- **Checks fail closed.** Only a clear yes passes. If the AI can't be reached, a file with a check is refused ("could not be checked right now"), not accepted. Tell the user this when they add a check to an important flow.
- To store the file anyway and decide later, chain `->onFailedCheck('report')` and read `$result['ai']->verify->passed` (and `->readable->passed`, `->find->passed`, `->expiry->passed`, `->moderate->safe`), or `$result['ai']->failedChecks()` for every check that failed.
- Only images and PDFs can be checked. Any other file uploaded where a check was asked for is refused.
- Write `verifyIf()` claims about the file, never about how a person looks. "A selfie" or "one person facing the camera" work; "a man" or "over 18" always fail.
- `moderate()` refuses `sexual`, `violence`, `hate` and `self_harm` by default, and only reports `drugs` and `weapons`. Pass your own list to change that.
- `classify([...])` and `ask()` never refuse anything.
- A pass means "looks right", not proof. For identity documents, keep a human review for anything high-stakes, and say so to the user.

**As a validation rule** the same checks give a normal validation error:

```php
$request->validate([
    'licence' => ['required', Documan::rule()->verifyIf('a driver licence')->find($user->last_name)],
]);
```

The rule makes its own AI request. Don't chain the same checks onto the upload too, or each file is checked twice and paid for twice. The rule only supports `verifyIf()`, `moderate()`, `readable()`, `find()`, `findExact()`, `notExpired()`, `notDuplicateOf()`, `usingAi()` and `usingModel()`. `notDuplicateOf()` runs first with no AI, so a copy is refused without a request.

## 5. Reading Text

- `extract(['name', 'expiry date'])` returns each field, `null` for fields not on the file, and dates as `YYYY-MM-DD`.
- `find('AB123456')` refuses a file without that text. The model is never told what is searched for; PHP matches, ignoring capitals, accents and spacing, and allowing one misread letter in words of six letters or more. Anything with a digit must match exactly. Use `findExact()` for no allowance. The result holds only `['AB123456' => true]`, never the text read, so don't add `extract()` just to log what `find()` saw.
- `notExpired($minDays)` refuses a document that has expired or will within that many days.
- PDFs work with every feature except `redact()`, up to 20 pages and 10 MB (`ai.pdf`).
- `readable()`, `extract()`, `find()`, `notExpired()` and `redact()` send the image at the `big` size (1600 px), which costs more. Don't chain them on uploads that don't need them.

## 6. Shaping Files

- **Smart crop** is automatic while AI is on: sizes with `'crop' => true` are cut around the subject.
- `suggestName()` gives readable names like `red-bicycle-a8f3k2.jpg`, without personal details or digits.
- `redact(['card number', 'faces'])` also stores `redacted_{base_name}` (in `$result['ai']->redact->file`). It is best effort: tell the user to check copies before relying on them, and show the redacted copy, not the original, to anyone who shouldn't see the details.

## 7. Background Analysis

`->inBackground(['photo_id' => $photo->id])` stores the upload at once and asks on the queue. `$result['ai']->queued` is `true`. The answer arrives as events, with your array as `$event->context`:

| Event | Handle it by |
| --- | --- |
| `Tekkenking\Documan\Events\FileAnalyzed` | saving `$event->result`, such as the alt text |
| `Tekkenking\Documan\Events\FileFailedCheck` | deleting, hiding or flagging the stored file |
| `Tekkenking\Documan\Events\FileAnalysisFailed` | retrying or flagging it: the file was never checked |

- A check that refuses uploads can't run in the background, because the file is already stored. `->inBackground()` with such a check throws. Either keep the check in the foreground, or add `->onFailedCheck('report')` and handle `FileFailedCheck`.
- On a real queue connection, a worker must be running, or nothing arrives.

## 8. Files Stored by Spatie Media Library or Another Package

If the app stores uploads with Spatie's laravel-medialibrary (or anything else), don't switch it to documan's storage. Use documan alongside it:

```php
$request->validate(['photo' => ['required', Documan::fileType('image'), Documan::notDuplicateOf($known)]]);

$photo = $request->file('photo');
Documan::removeHiddenData($photo);
$ai = Documan::analyze($photo)->describe()->suggestName()->focus()->run();
$fingerprint = Documan::fingerprint($photo);

$model->addMedia($photo)
    ->usingFileName($ai->name->fileName)
    ->withCustomProperties(['alt' => $ai->describe->alt, 'focus' => $ai->focus->toArray(), 'fingerprint' => $fingerprint])
    ->toMediaCollection('photos');
```

- `Documan::analyze($file)` takes an upload, a path, or a media item (read through its `stream()`, any disk). Chain features, then call `->run()`: nothing happens without it.
- `run()` reports checks and never refuses, unless `->onFailedCheck('reject')` is chained; then it throws `UploadRejected` (a 422). Without `'reject'`, an AI failure throws `DocumanAiException`, so catch it where an upload must still succeed.
- `addMedia()` moves the uploaded file. Call `removeHiddenData()`, `analyze()` and `fingerprint()` **before** it.
- `removeHiddenData()` changes the upload in place. Never call it on a media item; it throws.
- `redact()` leaves a temporary file at `$ai->redact->path`. Store it with `addMedia()` (which moves it) or delete it.
- For square thumbnails around the subject, use `->focalCropAndResize(400, 400, $media?->getCustomProperty('focus.left'), $media?->getCustomProperty('focus.top'))` in `registerMediaConversions()`. `left`/`top` are pixels of the upright photo.
- To check and describe in one request, chain the checks onto `analyze()` with `onFailedCheck('reject')` instead of adding `Documan::rule()` too.

## 9. Testing

Turn AI on in the test and fake the provider, so no request leaves the machine:

```php
config(['documan.ai.enabled' => true]);
$ai = Documan::fakeAi();   // every check passes

$this->post('/licences', ['licence' => UploadedFile::fake()->image('licence.jpg')])->assertSessionHasNoErrors();

$ai->assertSentCount(1);
```

- Give answers to test each case: `Documan::fakeAi(['verify' => ['passed' => false, 'reason' => 'This is a passport.']])` makes every `verifyIf()` fail. The README's Testing section lists every answer key (`describe`, `moderate`, `readable`, `classify`, `extract`, `find`, `expiry`, `ask`, `focus`, `name`, `redact`).
- For `find()`, fake the text the model read: `['find' => ['text' => "NAME: TEMITAYO ADEYEMI"]]`. For `notExpired()`, fake the date: `['expiry' => ['date' => '2020-01-31']]`.
- Test the AI being down with `Documan::fakeAi()->failWith(new \Exception('down'))`: a file with a check must be refused.
- `Documan::fakeAi()` also answers `Documan::analyze()`, and `Documan::rule()`.
- `$ai->assertNothingSent()` checks an upload didn't use AI.
- Test both the passing and the refused path of every check, including the 422 response.
- Never put real API keys in tests or fixtures.

## 10. Limits to Tell the User About

- AI checks are a strong first filter, not proof of identity.
- Redaction can miss an area.
- Duplicate detection misses cropped, rotated or edited copies.
- Smart crop and redaction work on images only, not PDFs.

Don't promise features beyond these. Check the README for the installed version.
