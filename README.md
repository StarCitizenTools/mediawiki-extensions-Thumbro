<div align="center">
👍🖼️😎
<h1>Thumbro</h1>
<blockquote><p><i>Can we get Thumbor for the wiki?<br>
We have Thumbor at home.<br>
Thumbor at home:
</i></p></blockquote>
</div>

**Thumbro** improves and expands thumbnail generation in MediaWiki. Instead of relying on a single tool, it automatically picks the most suitable image library for each file format — so every thumbnail comes out at the best quality and smallest size, with no manual tuning and room to add better libraries over time. Forked from [Extension:VipsScaler](https://www.mediawiki.org/wiki/Extension:VipsScaler).

## Features
- Picks the best-suited image library for each format ([libvips](https://www.libvips.org) or [libwebp](https://developers.google.com/speed/webp/docs/using)), instead of MediaWiki's default ImageMagick or GD
- Renders WebP thumbnails for GIF, JPEG, PNG and WebP, including animated ones
- Can offer [AVIF](docs/avif.md) to browsers that support it
- Lets you tune the encoding of each format
- Lets extensions add `<source>` elements to images through the `ThumbroBeforeProduceHtml` hook
- Adds a hidden link so web crawlers can reach the original image ([T54647](https://phabricator.wikimedia.org/T54647))
- Works with both the legacy parser and [Parsoid](https://www.mediawiki.org/wiki/Parsoid)

## Requirements
- [MediaWiki](https://www.mediawiki.org) 1.47.0 or later
- [libvips](https://www.libvips.org/install.html) 8.14 or later, for the `vipsthumbnail` and `vips` commands. It must be built with cgif (Debian's package is), or thumbnails of transparent animated GIFs may fail.
- PHP's [exif](https://www.php.net/manual/en/book.exif.php) extension, to tell which images are rotated. Debian's PHP packages include it. In the official PHP Docker images, run `docker-php-ext-install exif`.
- Recommended: [libwebp](https://developers.google.com/speed/webp/docs/using), for `cwebp` and `gif2webp`. They make smaller thumbnails of static WebP files and transparent animated GIFs. Without them, Thumbro uses libvips.
- Recommended: jpegtran, from [libjpeg-turbo](https://libjpeg-turbo.org), to rotate JPEG files without loss through [`action=imagerotate`](https://www.mediawiki.org/wiki/API:Imagerotate)
- Optional: [Imagick](https://github.com/Imagick/imagick), for the statistics on [Special:ThumbroTest](#comparing-thumbnails)

## Installation
1. Install the image libraries. On Debian-based systems:
```console
apt-get install libvips-tools webp libjpeg-turbo-progs
```
2. [Download](https://github.com/StarCitizenTools/mediawiki-extensions-Thumbro/archive/main.zip) the extension and place the files in a directory called `Thumbro` in your `extensions/` folder.
3. Add the following to the bottom of your `LocalSettings.php`, **after all other extensions**:
```php
wfLoadExtension( 'Thumbro' );
```
4. **✔️ Done** — visit Special:Version on your wiki to confirm the extension is installed.

## Configuration
> ℹ️ **Thumbro works out of the box — no configuration required.**

Name | Description | Default
:--- | :--- | :---
`$wgThumbroEnabled` | Use Thumbro for the wiki's thumbnails | `true`
[`$wgThumbroFormats`](docs/configuration.md#wgthumbroformats) | Formats that thumbnails are made in, such as [AVIF](docs/avif.md) | WebP
[`$wgThumbroLibraries`](docs/configuration.md#wgthumbrolibraries) | Paths of the image tools | `/usr/bin/…`
[`$wgThumbroOptions`](docs/configuration.md#wgthumbrooptions) | How each file type is resized and encoded | Tuned per type
`$wgThumbroMaxAnimatedArea` | Largest animation to keep animated, as width × height × frames. Bigger ones become a single static frame. | `25000000`
`$wgThumbroExposeTestPage` | Enable [Special:ThumbroTest](#comparing-thumbnails) | `false`
`$wgThumbroTestExpiry` | How long browsers cache the images on Special:ThumbroTest, in seconds | `3600`

### Rotated images
Leave MediaWiki's [`$wgShowEXIF`](https://www.mediawiki.org/wiki/Manual:$wgShowEXIF) on, as it is by default. With `$wgShowEXIF = false;`, rotated images get the wrong dimensions. If you turn it on later, run `php maintenance/run.php refreshImageMetadata --force` and purge the thumbnails of existing files.

### Shellbox
Thumbro supports [Shellbox](https://www.mediawiki.org/wiki/Shellbox), under the service name `thumbro`:
```php
$wgShellboxUrls['thumbro'] = 'http://shellbox.internal/shellbox';
```
The paths in `$wgThumbroLibraries` and `$wgJpegTran` then refer to the Shellbox server. Set a tool it does not have to `''`.

> ⚠️ If your wiki already sets `$wgShellboxUrls['default']`, Thumbro uses that server. Install the tools there, or opt out with `$wgShellboxUrls['thumbro'] = false;`.

## Comparing thumbnails
Special:ThumbroTest shows a file's current thumbnail next to Thumbro's:
```php
$wgThumbroExposeTestPage = true;
$wgThumbroEnabled = false; // Keeps the current thumbnails free of Thumbro
```
Use `$wgThumbroEnabled` for this, not `enabled` in `$wgThumbroOptions`: a file type that is off there cannot be compared.
