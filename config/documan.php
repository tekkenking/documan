<?php

return [
    'disk' => '',

    /**
     * Visibility for files uploaded to cloud disks (e.g. S3).
     *
     * 'public'  — uploaded files are publicly readable (default).
     * 'private' — uploaded files are private / require signed URLs.
     *
     * This can also be overridden at runtime via ->visibility('private').
     */
    's3_visibility' => 'public',

    /**
     * Expiry time (in minutes) for temporary/signed URLs on private remote disks.
     * Only used when s3_visibility is set to 'private' or ->visibility('private') is called.
     * Default: 1440 (24 hours)
     */
    's3_url_expiry' => 1440,

    'remote' => [
        'host_url' => '',
        'disk' => '',
    ],

    'externalAdapter' => [
        'enabled' => false,
        'adapter' => [
            'upload' => \Tekkenking\Documan\ExternalProviders\TinyPeexi\UploadAdapter::class,
            'show' => \Tekkenking\Documan\ExternalProviders\TinyPeexi\ShowAdapter::class,
        ],
    ],

    /**
     * Queue configuration for async image processing.
     *
     * When enabled, each resized image variant is processed by a queue worker
     * instead of blocking the HTTP request. The original file is always stored
     * synchronously first so the job has a source to read from.
     *
     * 'connection' — null uses the default queue connection (QUEUE_CONNECTION env)
     * 'name'       — null uses the default queue name
     */
    'queue' => [
        'enabled'    => false,
        'connection' => null,
        'name'       => null,
    ],

    /**
     * Remove hidden data from images before they are stored. Phone photos
     * often carry the GPS position they were taken at.
     *
     * 'all'      — remove everything but the orientation (default)
     * 'location' — remove only the GPS position, keep camera details
     * false      — store images exactly as uploaded
     *
     * Pixels are never re-encoded, so quality is unchanged. A config
     * published before this setting existed removes only the GPS position.
     * Override per call with ->stripMetadata('location') or ->keepMetadata().
     */
    'strip_metadata' => env('DOCUMAN_STRIP_METADATA', 'all'),

    /**
     * Give every image upload a 'fingerprint' in its result: 16 characters
     * that stay the same when the image is resized or re-saved. Keep it with
     * your record, then refuse copies with ->rejectDuplicateOf($fingerprints).
     * No AI needed. 'tolerance' is how many of 64 bits may differ (0-64).
     */
    'fingerprints' => ['enabled' => true, 'tolerance' => 6],

    /**
     * AI image analysis. Nothing is sent to any AI service until 'enabled'
     * is true. Images are sent as a small copy with no hidden data.
     */
    'ai' => [
        'enabled' => env('DOCUMAN_AI_ENABLED', false),

        // The connection used when a call doesn't name one with ->usingAi().
        'default' => env('DOCUMAN_AI', 'claude'),

        // Tried when the default connection fails or declines. null = don't.
        'fallback' => env('DOCUMAN_AI_FALLBACK'),

        // true = store uploads straight away and ask the AI on the queue;
        // the answer arrives as a FileAnalyzed event. Checks that refuse
        // uploads, and suggestName(), still wait. Per call: ->inBackground().
        'background' => env('DOCUMAN_AI_BACKGROUND', false),

        // Named connections. Add as many as you like, even two of the same
        // provider with different models. 'driver' is 'anthropic', 'openai',
        // or a class implementing \Tekkenking\Documan\Ai\AiDriver.
        'connections' => [
            'claude' => [
                'driver' => 'anthropic',             // composer require anthropic-ai/sdk
                'api_key' => env('ANTHROPIC_API_KEY'),
                'model' => env('DOCUMAN_CLAUDE_MODEL', 'claude-haiku-5-5'),
                'effort' => 'low',                   // low, medium or high
                'timeout' => 30,
            ],
            'gpt' => [
                'driver' => 'openai',                // no extra package needed
                'api_key' => env('OPENAI_API_KEY'),
                'model' => env('DOCUMAN_GPT_MODEL', 'gpt-6-luna'),
                'timeout' => 30,
            ],
        ],

        // The size of the copy sent: a name from defaultImageSizes, or
        // ['width' => 1024, 'height' => 1024]. Smaller is cheaper and faster.
        'send_size' => 'medium',

        // The size sent when text must be read, by extract(), find(),
        // notExpired() or readable(): small text needs the detail.
        'detail_send_size' => 'big',

        // PDFs are sent as they are, and only when a call asks for an AI
        // feature, such as ->find(). Longer or larger ones are refused.
        'pdf' => ['max_pages' => 20, 'max_bytes' => 10485760],

        // The language of descriptions and alt text.
        'language' => env('DOCUMAN_AI_LANGUAGE', 'en'),

        // Run on every image upload while AI is enabled. Skip it for one
        // call with ->withoutAi().
        'auto' => [
            'describe' => true,
            'moderate' => false,      // true refuses unsuitable images on every upload
            'smart_crop' => true,     // sizes with 'crop' => true are cut around the subject
            'suggest_name' => false,  // true stores files under readable names
        ],

        'features' => [
            'describe' => ['alt_max_length' => 125, 'max_tags' => 10],

            // The categories that fail ->moderate(). The others found are
            // only reported. All of them: sexual, violence, hate,
            // self_harm, drugs, weapons.
            'moderate' => ['block' => ['sexual', 'violence', 'hate', 'self_harm']],

            // How many times to ask where the areas to black out are (each
            // pass is a request; every area found is covered), and the margin
            // added around each, as a fraction of the image.
            'redact' => ['passes' => 2, 'padding' => 0.02],
        ],

        // 'continue' keeps the upload when the AI fails and puts the reason
        // in ['ai']['error']; 'throw' stops the upload with an exception.
        // An upload with a check (verifyIf, moderate, readable) is refused
        // when the AI fails, unless on_failed_check is 'report'.
        'on_failure' => 'continue',

        // What a failed check does: 'reject' stops the upload with an
        // UploadRejected exception (a 422 with a reason the uploader can
        // read) and stores nothing; 'report' stores the file and puts the
        // outcome in ['ai']. Override per call with ->onFailedCheck().
        'on_failed_check' => 'reject',
    ],

    /**
     * JPEG/WebP output quality (1-100). Also used for PNG compression (scaled to 0-9).
     */
    'imageQuality' => 90,

    /**
     * When true, a .webp copy is saved alongside every resized image.
     */
    'outputWebp' => false,

    /**
     * When true, a .avif copy is saved alongside every resized image. AVIF
     * is about half the size of a JPEG that looks the same, but takes about
     * ten times longer to make. Needs Imagick or GD built with AVIF support;
     * without it the copy is skipped and a warning is logged.
     */
    'outputAvif' => false,

    /**
     * AVIF quality (1-100). AVIF needs a lower number than JPEG for the same
     * look: at 70 it matches a JPEG at 90 at about half the size.
     */
    'avifQuality' => 70,

    /**
     * Maximum accepted upload size in bytes; set to 0 to disable the limit.
     */
    'maxUploadSizeBytes' => 20971520,
    'maxTotalUploadSizeBytes' => 41943040,

    /**
     * Maximum number of files and image variants accepted in one upload call.
     * Set either limit to 0 to disable it.
     */
    'maxFilesPerUpload' => 20,
    'maxVariantsPerUpload' => 20,

    /**
     * Maximum source or generated image pixels; set to 0 to disable the limit.
     */
    'maxImagePixels' => 40000000,

    /**
     * Delete behaviour.
     *
     * mode:
     *   'hard' — files are permanently removed from the disk (default).
     *   'soft' — files are moved to a trash folder on the same disk so they
     *             can be restored or audited later. Use Storage::disk()->delete()
     *             on the trashed path when you want to purge them for good.
     *
     * trash_folder:
     *   The folder name (relative to the disk root) used when mode = 'soft'.
     *   Defaults to 'trash'. Nested paths are supported (e.g. '.trash/documan').
     */
    'delete' => [
        'mode'         => 'hard',
        'trash_folder' => 'trash',
    ],

    /**
     * Only the dimensions can be changed.
     * More sizes can be added
     */
    'defaultImageSizes' => [
        'big' => ['width' => 1600,   'height' => 1600],
        'medium' => ['width' => 800,    'height' => 800],
        'thumbnail' => ['width' => 400,    'height' => 400],
        'small' => ['width' => 170,    'height' => 170],
        'tiny' => ['width' => 50,     'height' => 50],
    ],

    /**
     * The sizes to save if no size was selected during upload
     */
    'uploadDefaultImageSizes' => [
        // 'medium'
    ],

    /**
     * Theses are allowed extensions
     */
    'allowedFileExtensions' => [
        'image' => ['jpg', 'png', 'jpeg', 'gif', 'webp', 'avif', 'heic', 'heif'],
        'excel' => ['xlsx', 'xls', 'csv'],
        'document' => ['doc', 'docx'],
        'powerpoint' => ['ppt', 'pptx'],
        'pdf' => ['pdf'],
    ],

    /**
     * On a remote disk such as S3, showing a size first asks the provider
     * whether that variant exists, and falls back to the original when it
     * does not. That is one request per image shown. Set this to false to
     * skip the check and trust the name, which suits pages listing many
     * images; a variant that was never created then gives a broken link.
     */
    'verifyVariantExists' => true,

    /**
     * What ->as('avif') shows when a size has no copy in that format: when
     * outputAvif was off at upload, say, or for a format documan doesn't
     * make copies in, such as 'png'. true shows the size itself instead.
     * false throws a DocumanException, so the gap is found in development.
     */
    'copyFallback' => true,

    'returnUploadWith' => [
        'links' => true,
        'paths' => false,
    ],

    /**
     * What upload() and move() return for each file:
     * 'array'      - a plain array: $result['base_name'] (the default in 1.x)
     * 'object'     - a typed UploadResult that still reads like the array:
     *                $result->baseName, $result->copyLink('medium', 'avif')
     * 'Collection' - the older DocumanSingle / DocumanCollections objects
     */
    'defaultReturn' => 'array',
];
