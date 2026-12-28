# Configuration

The settings that need more than the line they have in the [README](../README.md#configuration). The defaults suit most wikis.

Each of these is an array. An entry you set replaces the whole default entry with that key, so write it out in full. Entries you do not set keep their defaults.

## `$wgThumbroFormats`
The formats thumbnails are made in (`webp` or `avif`), keyed by the file type of the source. `default` covers every type without its own entry.

Each value is a list, most preferred first. The last one is the fallback, which every visitor must be able to view. See [AVIF thumbnails](avif.md) before you add `avif`.

If the fallback cannot be used, Thumbro uses WebP instead. To use `avif` as the fallback for a file type, its [`$wgThumbroOptions`](#wgthumbrooptions) entry needs a `vips-avif` encoder without `when`, and no `minArea` or `maxArea`. By default, only JPEG and PNG have that.

Default:
```php
$wgThumbroFormats = [ 'default' => [ 'webp' ] ];
```

## `$wgThumbroLibraries`
The paths of the tools Thumbro runs, keyed by the library they belong to.

libvips' `vips` command rotates files for [`action=imagerotate`](https://www.mediawiki.org/wiki/API:Imagerotate). If your `libvips` entry has no `vips`, Thumbro looks for it next to `vipsthumbnail`.

Default:
```php
$wgThumbroLibraries = [
	'libvips' => [
		'vips' => '/usr/bin/vips',
		'vipsthumbnail' => '/usr/bin/vipsthumbnail',
	],
	'libwebp' => [
		'gif2webp' => '/usr/bin/gif2webp',
		'cwebp' => '/usr/bin/cwebp',
	],
];
```

## `$wgThumbroOptions`
How each file type is resized and encoded, keyed by MIME type. The defaults are in [`extension.json`](../extension.json), and [`docs/encoding`](https://github.com/StarCitizenTools/mediawiki-extensions-Thumbro/tree/main/docs/encoding) explains them.

For example, to encode JPEG files at a higher quality:
```php
$wgThumbroOptions['image/jpeg'] = [
	'enabled' => true,
	'resize' => [ 'options' => [] ],
	'encode' => [
		[ 'encoder' => 'vips-webp', 'options' => [ 'strip' => 'true', 'Q' => '90', 'effort' => '6' ] ],
		[ 'encoder' => 'vips-avif', 'options' => [ 'strip' => 'true', 'Q' => '70', 'effort' => '4' ] ],
	],
];
```

Key | Description
:--- | :---
`enabled` | Use Thumbro for this file type
`minArea`, `maxArea` | Optional: only handle files with an area in this range, in pixels
`resize` | `options` for loading and resizing the file with libvips
`encode` | The encoders to use, in order of preference

### Encoders
Each `encode` entry has an `encoder`, its `options`, and optionally a `when` condition. Thumbro uses the first entry that writes the wanted format, has its tool installed and meets its condition. End the list with an entry without `when`. If none can make a WebP thumbnail, Thumbro uses `vips-webp` with libvips' default quality.

Encoder | Writes | Animations | Options
:--- | :--- | :--- | :---
`vips-webp` | WebP | Yes | [webpsave](https://www.libvips.org/API/current/method.Image.webpsave.html)
`vips-avif` | AVIF | No | [heifsave](https://www.libvips.org/API/current/method.Image.heifsave.html)
`cwebp` | WebP | No | [cwebp](https://developers.google.com/speed/webp/docs/cwebp)
`gif2webp` | WebP | Yes, GIF only | [gif2webp](https://developers.google.com/speed/webp/docs/gif2webp)

`when` can require any of these to be `true` or `false`:

Condition | True if the file
:--- | :---
`animated` | is an animation
`alpha` | has transparency; only checked for animations within `$wgThumbroMaxAnimatedArea`
`underThreshold` | is within `$wgThumbroMaxAnimatedArea`
