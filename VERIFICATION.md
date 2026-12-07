# Compatibility verification — 7 December 2026

Base: `db4059e9b24c47cca59e31d69947ebec30fca477`, the Documan version locked by SimpooBusiness. Targeted TinyPeexi reference functionality was backported from `ae9b066e6a23b4aaa3dfdca03f472e654156f150`. Other newer features and framework requirement changes were excluded.

- PHP 8.4.13, installed Laravel 13 test dependencies: full suite **38 tests, 83 assertions**, passed. Source inspection and tests also corrected fluent `small()`/`medium()`/`thumbnail()` reads so they resolve a file in show mode rather than merely registering an upload size. Repeated property reads also resolve each requested size independently.
- Laravel 11 test harness: **9 reference integration tests, 29 assertions**, passed.
- Repeated those 9 checks against the application's unchanged locked Laravel **11.57.0** source: passed. The SDK compatibility backport was loaded alongside the application lockfile in an isolated test harness, without the application runtime bootstrap or environment.
- Tests use fake HTTP and fake filesystem disks. No provider calls, production records, schema changes, package publication or deployment occurred.
- Two existing application helper nullability deprecations occur under PHP 8.4; no warning suppression was introduced.

Fresh stable Laravel 11 dependency resolution is blocked by Composer advisories. No advisory ignore list or security-policy bypass was added. Passing locked-version compatibility tests do not resolve that separate application release gate. Other PHP/framework combinations are not claimed as tested.

Run the full suite with `TINYPEEXI_SRC=/absolute/path/to/compatible-sdk vendor/bin/pest`. Reference tests explicitly skip if the SDK source is unavailable; a release verification must provide it and confirm zero skips. Metadata columns and normal application upload/delete callers still need the application integration described in BACKWARD_COMPATIBILITY.md; package-level tests alone do not prove that the deployed application's writers retain IDs.
