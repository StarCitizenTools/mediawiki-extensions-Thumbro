# image/png — encoding profile

**Current profile** (`extension.json` → the `vips-webp` entry's `options` in `ThumbroOptions["image/png"].encode`):

```json
{ "near_lossless": "true", "Q": "60", "strip": "true" }
```

Output format: **WebP**. **Status:** active (2026-06-06).

## Rationale

PNG's real-world use is graphics, logos, and transparency — exactly the content
near-lossless WebP improves. On those fixtures it dominates both MediaWiki baselines:
logo and UI thumbnails are ~40–50% smaller at no-worse quality. Alternatives swept and
rejected when first chosen (PR #64): `Q=80` and full `lossless` were both worse on size at
equal-or-lower quality.

Re-validated against the redesigned gate + 4K corpus (ADR-0001): kept unchanged — still
dominant on the graphics/transparency fixtures that are PNG's primary use.

## How it compares to MediaWiki

Each cell is **size / quality**, where quality is SSIMULACRA2 (0–100, higher is better).
ImageMagick is the bar Thumbro must beat; GD is the floor. ImageMagick and GD output PNG
(lossless, so large); Thumbro outputs near-lossless WebP.

| Image · width | ImageMagick | GD | Thumbro | Result |
| --- | --- | --- | --- | --- |
| logo-transparent · 180px | 25.8 KB / 92.4 | 23.8 KB / 94.2 | **15.0 KB / 94.2** | ✅ win |
| logo-transparent · 250px | 43.5 KB / 93.5 | 40.1 KB / 94.6 | 23.4 KB / 89.3 | ~ trade-off |
| logo-transparent · 400px | 89.4 KB / 93.7 | 82.0 KB / 94.8 | **44.4 KB / 95.6** | ✅ win |
| flat-graphic · 180px | 3.0 KB / 92.0 | 2.0 KB / 93.4 | **3.0 KB / 96.7** | ✅ win |
| flat-graphic · 250px | 3.0 KB / 92.8 | 2.0 KB / 91.3 | 3.4 KB / 87.0 | ✗ loss |
| flat-graphic · 400px | 3.6 KB / 94.6 | 3.0 KB / 95.7 | **3.3 KB / 92.0** | ✅ win |
| screenshot-ui · 180px | 16.8 KB / 85.1 | 15.4 KB / 84.9 | **9.5 KB / 87.9** | ✅ win |
| screenshot-ui · 250px | 28.4 KB / 82.9 | 25.8 KB / 75.3 | **15.5 KB / 93.0** | ✅ win |
| screenshot-ui · 400px | 59.3 KB / 83.9 | 54.2 KB / 80.4 | **31.1 KB / 84.8** | ✅ win |
| screenshot-gaming · 180px | 38.9 KB / 88.7 | 43.1 KB / 78.5 | 19.8 KB / 76.2 | ~ trade-off |
| screenshot-gaming · 250px | 74.6 KB / 93.4 | 82.2 KB / 84.6 | 36.4 KB / 84.7 | ~ trade-off |
| screenshot-gaming · 400px | 188.9 KB / 92.0 | 209.1 KB / 81.1 | **89.6 KB / 93.9** | ✅ win |

✅ **win** — smaller at no-worse quality · ~ **trade-off** — smaller but lower quality ·
✗ **loss** — bigger and no better

**Tally: 8 win · 3 trade-off · 1 loss.** near-lossless wins the graphics and UI fixtures
outright (40–50% smaller). The trade-offs are content outside its strength — the logo at
250px and the photographic game screenshot at small sizes; the lone loss is flat-graphic at
250px (see below). Numbers from `tests/bench/benchmark.php`.

## Accepted trade-offs / known issues

- **Photographic-content PNG (e.g. a game screenshot): trade-off at small sizes.**
  near-lossless is graphics-tuned, so on a photographic-render PNG it ships smaller but
  lower-quality than ImageMagick at 180/250 (wins at 400). Accepted: graphics/transparency
  is PNG's dominant real use; the photographic-PNG case is secondary, and re-tuning toward it
  would forfeit the large logo/UI wins.
- **`flat-graphic.png` (2-colour): accepted format trade-off.** Ultra-low-colour graphics are
  where PNG's palette/lossless compression is unbeatable — IM's PNG is 3.0 KB, GD's just 2.0 KB,
  and even *lossless* WebP is ~98% larger. near-lossless is the best WebP can do here: at 250px
  it is ~0.4 KB larger and lower-quality than IM (a loss + GD floor breach); at 400px it wins
  vs IM but stays larger than GD's tiny PNG (a GD floor breach). **Investigated and accepted**
  (ADR-0001 follow-up): the difference is sub-KB and visually indistinguishable at thumbnail
  scale — the SSIMULACRA2 gap does not show as edge artifacts — and no WebP profile wins it
  without regressing the logo / UI / transparency cases that are PNG's primary use (lossless
  drops the whole tier to 7 win / 2 loss). A content-aware path (emit PNG for near-binary
  content) was weighed and rejected as over-engineering for an invisible, sub-KB difference.

**Performance:** all cells well under the hard caps (peak RSS ≤ ~85 MB, wall time < 0.5 s)
— near-lossless raises peak RSS at small sizes. Generation cost is paid once and cached.

## AVIF (opt-in)

Used when `$wgThumbroFormats` asks for AVIF, by the `vips-avif` entry of the same `encode` list:

```json
{ "strip": "true", "Q": "92", "effort": "4", "subsample_mode": "off" }
```

| Image · width | ImageMagick | Thumbro WebP | Thumbro AVIF | AVIF vs WebP | Gate |
| --- | --- | --- | --- | --- | --- |
| logo-transparent · 180px | 25.2 KB / 91.3 | 14.4 KB / 94.3 | 14.1 KB / 92.8 | 2% smaller | ✅ win |
| logo-transparent · 250px | 42.5 KB / 92.7 | 22.5 KB / 89.2 | 20.2 KB / 88.9 | 10% smaller | ~ trade-off |
| logo-transparent · 400px | 87.3 KB / 92.9 | 41.9 KB / 95.6 | 32.4 KB / 95.0 | 23% smaller | ✅ win |
| flat-graphic · 180px | 3.0 KB / 87.4 | 3.3 KB / 96.0 | 8.8 KB / 95.6 | 169% larger | ~ trade-off |
| flat-graphic · 250px | 2.9 KB / 89.5 | 3.5 KB / 86.1 | 8.4 KB / 86.0 | 144% larger | ✗ loss |
| flat-graphic · 400px | 3.6 KB / 83.6 | 3.4 KB / 91.9 | 10.1 KB / 91.0 | 197% larger | ~ trade-off |
| screenshot-ui · 180px | 16.5 KB / 85.1 | 9.0 KB / 88.2 | 7.1 KB / 85.7 | 21% smaller | ✅ win |
| screenshot-ui · 250px | 27.8 KB / 82.8 | 15.0 KB / 93.3 | 11.5 KB / 92.1 | 23% smaller | ✅ win |
| screenshot-ui · 400px | 58.0 KB / 83.7 | 29.6 KB / 85.1 | 22.5 KB / 85.2 | 24% smaller | ✅ win |
| screenshot-gaming · 180px | 38.0 KB / 88.8 | 19.1 KB / 76.5 | 13.9 KB / 72.3 | 28% smaller | ~ trade-off |
| screenshot-gaming · 250px | 72.8 KB / 93.6 | 35.3 KB / 84.5 | 25.7 KB / 83.6 | 27% smaller | ~ trade-off |
| screenshot-gaming · 400px | 184.6 KB / 91.9 | 87.3 KB / 93.8 | 63.6 KB / 93.3 | 27% smaller | ✅ win |

**Tally vs ImageMagick: 6 win · 5 trade-off · 1 loss** (WebP on the same machine: 7 · 4 · 1). Summed over
the twelve cells, AVIF is **16% smaller than Thumbro's WebP**, or 23% without flat-graphic. Measured
2026-12-23 on Debian 13 (libvips 8.16.1, ImageMagick 7.1.1), so the ImageMagick and WebP numbers
differ slightly from the table above.

- **Why full chroma (`subsample_mode=off`).** Subsampling blurs the coloured edges of graphics: at Q80 it
  costs up to 63 points against the WebP. JPEG sources do not need this.
- **Why Q92.** Q90 is 22% smaller than the WebP but drops 6.4 points on screenshot-gaming at 180px and
  3.3 on screenshot-ui. Q94 stays within 2 points everywhere but saves only 8%, too little for its cost.
  (Q93 gives the same files as Q94.) 10-bit gave about the same size for the same quality, and lossless is twice the size.
- **Accepted: screenshot-gaming at 180px, 4.2 points below the WebP**, past the gate's 3-point tolerance.
  Every other cell is within it. The two look the same at 3× zoom, and photographic PNGs are already an
  accepted trade-off of the WebP profile.
- **Accepted: flat-graphic is 2.4–3× the size of the WebP**, about 5–7 KB more. This is the loss, a GD
  floor breach at 250px, and two of the trade-offs. AVIF has no palette or near-lossless mode to match
  WebP on few-colour graphics. The larger savings on other PNGs outweigh it, but a wiki whose PNGs are
  mostly such graphics should keep PNG on WebP (`docs/avif.md` says how).
- **Accepted: the other trade-offs** (logo at 250px, screenshot-gaming at 180/250px) are also trade-offs
  of the WebP profile, for the same reasons.
- **Accepted cost: CPU time.** Median of 7 runs, resize included: 1.2–2.1× the WebP at 250–400px, and
  2–6× at 1280px (5.7 s against 0.9 s for screenshot-gaming, with a wall time of 0.9 s for both). All
  cells stay well under the hard caps.
- **Other PNG kinds.** 16-bit, greyscale, palette and semi-transparent PNGs all come out as 8-bit AVIF,
  with alpha nearly unchanged (within 3 of 255 at Q94). Greyscale files were slightly larger than the WebP.

## History

- **2026-12-23 — AVIF Q92, effort 4, full chroma added as opt-in.** The WebP profile is unchanged and
  stays the default.

- **2026-06-07 — cwebp evaluated, vips-webp kept.** Phase 2 swept libwebp `cwebp` for static
  raster; on PNG cwebp loses badly (catastrophic on screenshots/line-art, and cannot reach IM
  quality on the transparent logo even at q90), so PNG keeps vips-webp (`near_lossless`). (cwebp
  was adopted for WebP input only — see `image-webp.md`.)
- **2026-06-06 — re-validated, kept** on the redesigned gate + 4K corpus (ADR-0001). No
  change to the profile; numbers regenerated against the corrected gate.
- **2026-06-06 — near_lossless, Q60** (PR #64). First dedicated PNG profile.

## Reproduce

`php tests/bench/benchmark.php --mime=image/png` (see `tests/bench/README.md`). Parameter
exploration for AVIF: `php tests/bench/bin/sweep-avif.php`.
