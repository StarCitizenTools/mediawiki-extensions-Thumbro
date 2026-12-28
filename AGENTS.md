# AGENTS.md

## Overview

Thumbro is a MediaWiki extension (requires MW 1.47+ and PHP 8.3+) that improves and expands thumbnail generation. It registers media handlers (currently libvips via `vipsthumbnail`) that hook into MediaWiki's `BitmapHandlerTransform` pipeline to produce higher-quality thumbnails per MIME type. PHP drives transform shell-out and hook integration; a `Special:ThumbroTest` page (with a small jQuery + CSS comparison module) lets sysops compare default vs Thumbro output.

## Verification

Run only what's relevant to the files you changed.

| Files changed | Command |
| --- | --- |
| `*.php` | `composer preflight` (lint, style, Phan, and PHPUnit) |
| `*.js` | `npm run lint:js` |
| `*.less`, `*.css` | `npm run lint:styles` |
| `i18n/` | `npm run lint:i18n` |

Auto-fix commands: `composer fix` (PHP), `npm run lint:fix:js` (JS), `npm run lint:fix:styles` (styles).

**Preflight**: Run `npm run preflight` to execute all Node-based lints in one command. Run `composer preflight` in the [dev environment](#dev-environment) to execute all PHP lints, style checks, Phan static analysis, and PHPUnit tests.

**Always run the relevant checks before committing.** Read the full output — PHPCS warnings must be fixed, not just errors. The command exits 0 even with warnings, so do not treat exit code alone as a pass.

### Dev environment

PHP checks, PHPUnit and browser tests need a running MediaWiki that serves this checkout. Use the first that applies:

1. An environment the user has named.
2. A disposable one you start yourself with [mwenv](https://github.com/ProfessionalWiki/mwenv), which needs no MediaWiki installation.
3. A MediaWiki installation that contains this checkout, such as MediaWiki-Docker, when the task needs its content or extensions.

Ask the user only if none of these can run, or the task needs something a fresh wiki lacks. Don't destroy an environment you didn't create: its database may hold the user's test content.

Whichever you use, it needs PHP's exif extension and what CI's PHP jobs get (`.github/workflows/ci.yml`): load each extension in `extra-extensions`, and require each package in `extra-composer-packages` into MediaWiki with Composer, without loading it.

mwenv's PHP lacks the exif extension that Thumbro requires, so the first `mwenv start` fails at
`update.php`. Run `mwenv run --root -- docker-php-ext-install exif`, then `mwenv stop` and
`mwenv start`.

Note: the `vipsthumbnail` binary (libvips) must be available in the environment for runtime thumbnail generation, but is not required for lint/test/Phan.

### PHPUnit

PHPUnit tests live under `tests/phpunit/` (auto-discovered via `TestAutoloadNamespaces` in `extension.json`). Run them in the [dev environment](#dev-environment), from MediaWiki's root directory (`../..` from this checkout):

```sh
composer phpunit -- extensions/Thumbro/tests/phpunit
```

Integration tests (those needing MediaWiki services, e.g. media-handler tests that exercise `normaliseParams`) go under `tests/phpunit/integration/`; pure unit tests go under `tests/phpunit/unit/`.

## Coding conventions

### PHP

- All files start with `declare( strict_types=1 );`
- Use native PHP types (properties, parameters, return values); use PHPDoc only for collection types like `string[]`
- Always use MediaWiki-namespaced imports (`use MediaWiki\Title\Title;`), never legacy shims (`use Title;`)

### JavaScript

- Vanilla JS / jQuery via MediaWiki's ResourceLoader
- The `jquery.ucompare` module is a jQuery plugin — keep it self-contained and namespaced under `$.fn.ucompare`

### LESS/CSS

- Styles live alongside their module under `modules/<module>/`

### extension.json

`extension.json` is the source of truth for how the extension is wired — ResourceLoader modules, hooks, config variables, and dependencies are all declared here.

- When adding or removing files under `modules/`, update the corresponding `scripts` or `styles` list in `extension.json`
- Config variables are declared under `config` in `extension.json` (prefixed `wgThumbro`); the `thumbro` config registry resolves them
- Document config for users in the README's table; details go in `docs/configuration.md` or `docs/avif.md`
- Hook handlers are wired through `HookHandlers` → `Hooks`; new hook subscriptions go through the `main` handler unless there's a reason to split

### Media handlers

A transform is a **resize → encode** pipeline (`includes/Backend/`): libvips resizes; a
pluggable **`Encoder`** writes the thumbnail. The `EncodePipeline` coordinator wires the two stages;
`CommandPlanRunner` executes the planned commands, together, as one boxed command.

- **Running tools:** every external tool runs through `Shell/BoxedShell` (a Shellbox
  `BoxedCommand` with Thumbro's sandbox flags), never `Shell::command()`. It may run on another
  server (`$wgShellboxUrls['thumbro']`), so commands only see their declared input files, refer
  to them by boxed name (`CommandPlan::SOURCE`/`outputFor()`), and binaries are checked with
  `BoxedShell::canRun()`, not `is_executable()`.

- **Encoders** live under `includes/Backend/Encoder/` and implement `Encoder`, declaring their
  capabilities (`isAvailable`, `supportsAnimation`, `supportsAlpha`, `requiresResizedInput`,
  `intermediateFormat`) and owning their own option formatting. Today: `vips-webp` (libvips
  `webpsave`; *fused* — resizes and encodes in one command) and `gif2webp` (libwebp;
  *encode-only* — consumes a vips-resized intermediate via the `VipsResizer` seam). A new encoder
  (e.g. cwebp) implements `Encoder` and is registered by name in `ServiceWiring`.
- **Output format** (rationale: `docs/encoding/README.md`). `wgThumbroFormats` maps an input MIME
  type (or `default`) to an ordered list of formats, most preferred first; the last is the fallback,
  which the plain thumbnail URL has. `OutputFormatResolver` reads it, and the handlers'
  `getThumbType()` names thumbnails from it. The coordinator takes the wanted format from the
  destination's extension (WebP if Thumbro does not write that one) and only uses encoders whose
  `outputFormat` matches. Mistakes in this config are logged, never thrown, since thumbnails are named
  while pages render. `vips-avif` is only available when `VipsAvifSupport` finds libvips can write it.
- **Preferred formats** (those before the fallback) are offered as extra `<source>` elements.
  `AlternateFormats` decides which ones a file gets, and `normaliseParams()` refuses any other. Browsers
  do not fall back when a `<source>` fails to load, so only offer what can be made. Their names carry
  the format (`avif-250px-Foo.jpg.avif`); see `ThumbroHandlerTrait`.
- **Config is self-describing.** Each `wgThumbroOptions["<mime>"]` block declares `enabled`, a
  `resize` stage (`options` = vips load/resize opts), and an ordered `encode` list. Each entry
  names an `encoder`, its own `options` bag, and an optional `when` capability guard
  (`animated`/`alpha`/`underThreshold`). `EncoderRouter` picks the first entry whose `when` the
  file satisfies; a `when`-less entry is the catch-all. There are no per-library special-cases in
  the resolver — it hands each encoder its options verbatim.
- Binaries are configured under `wgThumbroLibraries`, keyed by library, each mapping its binaries
  by name to their paths (`libvips` → `vipsthumbnail`; `libwebp` → `gif2webp`, `cwebp`).
- **Routing/policy is visible in config, not buried in code.** The coordinator builds the file's
  traits (animated; alpha — probed only when it can matter; area vs `$wgThumbroMaxAnimatedArea`
  → `underThreshold`), drops encoders whose tool is absent, routes via the `when` list, and
  derives frame loading: `n=-1` only when the chosen encoder will emit animation, otherwise the
  vips default (first frame).
- **GIF** is the multi-branch example, now expressed as its `encode` list: transparent animated
  under threshold → `gif2webp`; opaque animated under threshold → `vips-webp` (animated WebP, all
  frames); static or over-threshold → `vips-webp` (first frame). A missing gif2webp binary drops
  that entry, so the transparent case falls through to `vips-webp`.
- **Rotation** (`action=imagerotate`) replaces the original file, so it is not a thumbnail
  transform and has no benchmark. See `Image/Rotator` and each handler's `getRotationSaveOptions()`.

### Image HTML under both parsers

Thumbro's image markup (the `<picture>` wrapper with its `<source>` elements, and the hidden
crawler anchor) must come out the same under the legacy parser and Parsoid. The two parsers
build media HTML differently, so each has its own path; the markup itself lives in shared
helpers (`Linker/PictureSource`, `Linker/AlternateSources`, `Linker/CrawlerAnchor`) so the paths cannot drift.

- **Legacy parser:** `ThumbroThumbnailImage::toHtml()` renders everything.
- **Parsoid** never calls `toHtml()`; it builds the media DOM itself from core's file info.
  - The crawler anchor is added during the parse by `Parsoid/CrawlerAnchorProcessor` (a
    `ParsoidModules` DOM processor), so it is in the canonical Parsoid HTML.
  - The `<picture>` wrapper is added to read views by `Parsoid/ParsoidPictureWrapper`, from the
    `OutputTransformFirstStage` hook, on the DOM that core's own output stages go on to use. It
    must not go into the canonical Parsoid HTML that the parser cache stores and editors load:
    VisualEditor takes the media element's parent as its link wrapper, so a `<picture>` there
    would make it read the image as unlinked.
- Both Parsoid paths act only on files whose handler is one of Thumbro's
  (`MediaHandlers::isThumbroHandler()`), as `toHtml()` only renders those.
- `tests/phpunit/integration/ParserParityTest.php` renders the same wikitext with both parsers
  and compares this markup; extend it when changing either path.
- `tests/phpunit/integration/Parser/crawlerAnchor.txt` is a parser test file for the crawler
  anchor. `CrawlerAnchorParserTest` runs it with Thumbro's JPEG handler, including Parsoid's
  round-trip modes, which fail if the anchor changes the wikitext Parsoid writes back on save.
  Keep it out of `tests/parser/`: core's own parser test suites read every file there and
  would run it with their mock media handlers.

### Benchmarking handlers (required)

Every handler must demonstrably improve on default MediaWiki on the axes Thumbro
optimises: **file size** and **perceptual quality** (SSIMULACRA2), within hard
**performance** caps (wall time + peak RSS). MediaWiki's default scaler is **GD**
(`$wgUseImageMagick = false`); **ImageMagick** is the typical configured path. The gate
treats **ImageMagick as the binding pass/fail baseline** and **GD as a never-regress
floor** (see `docs/adr/0001-image-benchmark-gate.md`).

- Harness: `php tests/bench/benchmark.php` (see `tests/bench/README.md` for dev deps + setup).
- Quality metric: **SSIMULACRA2** (bands: ≥90 visually lossless, ≥70 high, ≥50 medium).
- Acceptance rule (full detail in `tests/bench/README.md`):
  **dominance vs ImageMagick** — smaller at no-worse quality, or higher quality at
  no-larger size — where a SSIMULACRA2 gap within the noise-tolerance counts as a tie.
  GD must not regress (floor). Performance is a safety cap, not a dominance axis: hard
  caps (quality ≥ 50, wall-time ≤ 3 s static / 10 s animated, peak RSS ≤ 512 MB) FAIL a
  candidate outright, and soft budgets flag regressions. A genuine trade-off is
  **INCOMPARABLE** and needs a recorded decision.
- **PR requirement:** any new or changed handler/option set must include harness
  results and pass the gate; INCOMPARABLE results need an explicit recorded decision.
- **Trade-off principle:** generation cost is paid once and cached; the size/quality
  win is paid on every view, forever. A memory or time regression that stays within the
  hard caps is therefore acceptable when it buys a real size/quality gain — prefer the
  smaller, higher-quality thumbnail even when it costs more to produce.
- **Recorded decisions:** each MIME's encoding profile, its rationale, and trade-offs live
  in a per-MIME living doc under `docs/encoding/` (e.g. `docs/encoding/image-jpeg.md`) —
  updated in place when the profile changes. Every INCOMPARABLE verdict and every accepted
  memory/time regression must be recorded there, with the reasoning. (Gate *methodology* —
  how the benchmark itself works — lives in `docs/adr/`.)

### Commits

- Use [Conventional Commits](https://www.conventionalcommits.org/) (e.g. `fix:`, `feat:`, `refactor:`)
- Use `ci:` or `chore:` for non-user-facing changes (tooling, config, dependencies)
- The benchmark harness (`tests/bench/`) is non-user-facing dev tooling: scope its commits
  with `test:` or `chore:` (e.g. `test(bench):`), never `feat:`/`fix:`. release-please groups
  the changelog by commit **type** (not scope), so the type — not the `bench` scope — is what
  keeps these out of the release notes. The hidden types are set explicitly in
  `release-please-config.json` (`changelog-sections`): `test`, `chore`, `docs`, `refactor`,
  `style`, `build`, `ci` are hidden; `feat`, `fix`, `perf`, `revert` show.

### i18n

- Any user-facing string needs a message key in `i18n/en.json`
- Every key in `en.json` must also have a documentation entry in `i18n/qqq.json`
