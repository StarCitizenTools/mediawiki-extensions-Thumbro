<?php

$cfg = require __DIR__ . '/../vendor/mediawiki/mediawiki-phan-config/src/config.php';

// Imagick is an optional PECL extension; provide stubs so Phan can type-check
// Imagick code paths that are gated on extension_loaded( 'imagick' ).
$cfg['autoload_internal_extension_signatures']['imagick'] = __DIR__ . '/stubs/imagick.phan_php';

// MediaWiki 1.47, the oldest version Thumbro supports, requires PHP 8.3.
$cfg['minimum_target_php_version'] = '8.3';

return $cfg;
