# AVIF thumbnails

Thumbro makes WebP thumbnails by default. It can also offer AVIF to browsers that support it:
```php
$wgThumbroFormats['default'] = [ 'avif', 'webp' ];
```

AVIF thumbnails are usually smaller than WebP at similar quality. They take noticeably more CPU time to encode, especially at large sizes, and offering both formats stores up to twice as many files.

## Before you enable it
- **Install an AV1 encoder for libvips.** On Debian-based systems, install `libheif-plugin-aomenc`. Without one, Thumbro keeps using WebP and logs a warning. It remembers whether AVIF works for up to an hour, so a change can take that long to show.
- **Send `.avif` files as `image/avif`** from your web server.
- **Set up a [404 handler](https://www.mediawiki.org/wiki/Manual:Thumb_handler.php)** (recommended). Without one, AVIF thumbnails are encoded while a page is being rendered. Parsoid pages also look each one up in file storage whenever they are not served from the output cache.
- **Raise the rate limit** if you have a 404 handler. MediaWiki counts these AVIF thumbnails as non-standard, and by default lets a visitor trigger only 70 new ones per 30 seconds. Images over the limit appear broken until the page is reloaded. Set `renderfile-nonstandard` in [`$wgRateLimits`](https://www.mediawiki.org/wiki/Manual:$wgRateLimits) to match `renderfile`.

## Which images get it
JPEG, PNG and static WebP files. These stay WebP:
- GIF and animated WebP
- Images too small to have an AVIF thumbnail for high-density screens
- The `<img>` itself, the API and link previews. AVIF is an extra `<source>` in the image's `<picture>`.

PNG graphics with only a few flat colours are an exception to the savings: their AVIF thumbnails are often larger than the WebP ones. If your PNGs are mostly of that kind, keep them on WebP:
```php
$wgThumbroFormats['image/png'] = [ 'webp' ];
```

## AVIF without WebP
`[ 'avif' ]` alone replaces WebP, for JPEG and PNG files only. It stores fewer files, but visitors and services that cannot read AVIF see no image.

Wikis that share a file repository must all make this choice the same way, since they link to each other's thumbnails by name.

## Turning it off
Cached pages still link to AVIF thumbnails after you stop offering them, or when the server can no longer write them. Those not made yet appear broken. To renew the cached pages, set [`$wgCacheEpoch`](https://www.mediawiki.org/wiki/Manual:$wgCacheEpoch) to the current time, and purge your CDN if you have one.
