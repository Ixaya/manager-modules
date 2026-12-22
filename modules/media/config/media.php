<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| Media library (module media)
| -------------------------------------------------------------------------
| A project overrides any of these by shipping its own
| application/config/media.php: this file is the default, not the copy.
*/

// Largest upload accepted, in bytes.
$config['media_max_bytes'] = mgr_env_int('MEDIA_MAX_BYTES', 10 * 1024 * 1024);

// Detected content types the library stores, with the extensions a stored name may carry for each.
// The decision is taken on the detected type, never on the extension the caller sent.
$config['media_allowed_types'] = [
	'image/jpeg' => ['jpg', 'jpeg'],
	'image/png' => ['png'],
	'image/gif' => ['gif'],
	'image/webp' => ['webp'],
	'application/pdf' => ['pdf'],
	'text/plain' => ['txt'],
	'text/csv' => ['csv'],
	'application/zip' => ['zip'],
	'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
	'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
];

// Detected content refused whatever the name says: code, pages and executables inside a file
// named like an image or a document.
$config['media_refused_mime_types'] = [
	'text/x-php',
	'application/x-php',
	'text/x-httpd-php',
	'application/x-httpd-php',
	'text/x-httpd-php-source',
	'application/x-httpd-php-source',
	'text/html',
	'application/xhtml+xml',
	'image/svg+xml',
	'application/javascript',
	'text/javascript',
	'application/x-executable',
	'application/x-sharedlib',
	'application/x-dosexec',
	'application/x-shellscript',
	'application/x-msdownload',
];

// Image variants written on upload, each an exact width x height: `crop` cover-crops,
// otherwise the image is fitted inside the box and padded. `quality` applies to JPEG and WebP.
$config['media_variants'] = [
	'thumb' => ['width' => 160, 'height' => 160, 'crop' => true, 'quality' => 82],
	'card'  => ['width' => 640, 'height' => 360, 'crop' => true, 'quality' => 85],
	'wide'  => ['width' => 1280, 'height' => 720, 'crop' => false, 'quality' => 88],
];

// Largest total each scope may hold, in bytes; 0 (or a scope left out) means no quota.
$config['media_quota_bytes'] = ['default' => 0];

// Folder a file lands in when the request names none.
$config['media_default_folder'] = 'root';

// Storage root, relative to the project root and outside the web root.
$config['media_storage_root'] = mgr_env('MEDIA_STORAGE_ROOT', 'private/media/library');

// Seconds the browser may cache a served file.
$config['media_cache_max_age'] = mgr_env_int('MEDIA_CACHE_MAX_AGE', 3600);

// Records per page when the listing request names none.
$config['media_per_page'] = mgr_env_int('MEDIA_PER_PAGE', 20);
