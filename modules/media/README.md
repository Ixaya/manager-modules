# ixaya/manager-module-media

A media library for [Ixaya Manager](https://github.com/Ixaya/Manager): upload,
list, search, rename and delete files and images, with image variants declared
by configuration, a served path nobody can guess, and three separate
permissions.

| | |
|---|---|
| package | `ixaya/manager-module-media`, `type: ixaya-manager-module` |
| module | `media` — the name its `module.json` declares |
| contract | `1` |
| framework | `manager: ^2.5` |
| tables | `media_file`, `media_reference` (prefix `media_`) |
| dependencies | `php ^8.3`, `ext-fileinfo`, `ext-gd` — nothing else |

## What is in here

| Path | What it is |
|---|---|
| `module.json` | the manifest: contract v1 fields and the table prefix the module owns |
| `composer.json` | the package; it requires nothing the framework does not already ship |
| `config/media.php` | the defaults: accepted types, size ceiling, variants, quota, storage root |
| `controllers/api/Files.php` | the REST endpoints |
| `libraries/Media_lib.php` | upload, listing, rename, delete, references, delivery |
| `libraries/Media_variants.php` | the image variants, written on upload |
| `libraries/Media_serve.php` | the headers a stored file is served with |
| `libraries/Media_name.php` | the display name a caller's name becomes |
| `libraries/Media_access.php` | the three permissions and their declared gate |
| `models/Media_file.php` | one row per stored file |
| `models/Media_reference.php` | who uses a file |
| `migrations/default/*` | the two tables, each with its own `down()` |
| `tests/*` | the suite: refusals, exact variant sizes, headers, references |
| `LICENSE` | MIT, Copyright (c) 2026 Ixaya |

## Install

```bash
composer require ixaya/manager-module-media
```

The package root **is** the module root: `module.json`, `controllers/`,
`libraries/` sit at the top of the package — the same tree a project keeps in
`application/modules/media/`. 2.5.x resolves a module by directory name under a
module location and still does not look in `vendor/`, so one link puts the package
where both the HMVC loader and `manager/tools` find it (this is the step
`tools/ci-consumer-project.sh` of the monorepo makes; it goes away with
`t_ebc96500`):

```bash
ln -sfn ../../vendor/ixaya/manager-module-media application/modules/media
```

```php
// application/config/modules.php — the registry decides what routes
$config['modules_registry'] = true;
$config['modules'] = [
	// ...the modules the project already lists...
	'media' => ['enabled' => true],
];
```

Then register the framework hook (`MGR_Bootstrap::modules` in
`application/config/hooks.php`, shipped commented out) and run, from the project
root:

```bash
bash bin/cli_run.sh manager/tools/modules verify media --lint
bash bin/cli_run.sh manager/tools/migrate
```

Version 2.5.2 has no `modules enable` command — `manager/tools` implements
`modules list` and `modules verify` only. Listing the module in
`application/config/modules.php` *is* the enable step.

`modules list` then reports `media 0.2.0 contract 1 enabled` through the link,
and before the migrations run `manager/tools/plan` names the runner target as
`modules:media:default … pending:2`; after them, `pending:0` and the two tables
exist.

## The endpoints

| Method and path | Permission | What it does |
|---|---|---|
| `GET /media/api/files` | `media.file.view` | one page: `search` (name, tags, folder), `folder`, `scope`, `page`, `per_page` |
| `POST /media/api/files/create` | `media.file.upload` | stores the multipart `file`, with `folder`, `scope`, `tags` |
| `GET /media/api/files/get/{token}` | `media.file.view` | one file, its variants and who references it |
| `POST /media/api/files/rename` | `media.file.upload` | `token` + `name`; the content's extension is kept |
| `POST /media/api/files/delete` | `media.file.delete` | `token`, and `force` to delete a referenced file |
| `GET /media/api/files/view/{token}` | `media.file.view` | serves the file: inline for an image, an attachment for everything else |
| `GET /media/api/files/view/{token}/{variant}` | `media.file.view` | serves one variant |

The three permissions are separate on purpose: publishing a file is not
deleting it. They are resolved in `Media_access`, which hands the slug
(`media.file.view`, `media.file.upload`, `media.file.delete`) to the framework's
`MGR_Auth` seam when the installed framework ships one — that is what lets a
project running `ixaya/manager-module-rbac` grant or deny by group and by user.
A framework without the seam (2.5.2) answers with the gate each action
declares:

| Action | Group | Level that also passes |
|---|---|---|
| `view` | `members` | 1 |
| `upload` | `members` | 5 |
| `delete` | `admin` | 10 |

Both paths accept an API key (`X-API-KEY`) or a signed-in session, because the
serving endpoint is what an `<img src>` calls and a browser cannot send a key.

## What is refused, and with which message

| Situation | Status | Message |
|---|---|---|
| no `file` field | 400 | ``The `file` file field is required.`` |
| empty file | 400 | `The file is empty.` |
| over `media_max_bytes` | 413 | `The file is larger than the 65536 bytes allowed.` |
| content that is code or a page | 415 | `The file content is not allowed (detected text/x-php).` |
| detected type outside `media_allowed_types` | 415 | `The file type application/octet-stream is not allowed.` |
| extension that does not match the content | 415 | `The file name extension does not match its content (detected image/png).` |
| upload that would exceed the scope's quota | 507 | `The default quota of 60 bytes would be exceeded.` |
| delete of a referenced file | 409 | `The file is referenced by audit (1), wiki (1). Pass force to delete it anyway.` |

The decision is taken on the bytes: `finfo` on the uploaded temp file, plus one
look at the first 2 KB for a PHP open tag, so a `.php` renamed `.png` is refused
for its content even when the detector calls it `text/plain`.

## Names and storage

Nothing a caller sends becomes a path. The stored name is
`<32 hex chars>.<extension of the detected type>`, the directory is
`<storage root>/<scope>/<first two hex chars>/`, and the row carries a second
random token that is what the URL names. The display name is sanitized ASCII —
accents folded, everything else turned into `-`, the extension replaced by the
one of the content — and it is only ever used as a download name.

The default storage root is `private/media/library`, outside the web root:
nothing serves those bytes except `Media_lib::delivery()`.

## Variants

```php
// application/config/media.php
$config['media_variants'] = [
	'thumb' => ['width' => 160,  'height' => 160, 'crop' => true,  'quality' => 82],
	'card'  => ['width' => 640,  'height' => 360, 'crop' => true,  'quality' => 85],
	'wide'  => ['width' => 1280, 'height' => 720, 'crop' => false, 'quality' => 88],
];
```

Every variant is written on upload and is exactly `width x height`:
`crop => true` cover-crops (the box is filled, the overflow is cut), `crop =>
false` fits the image inside the box and pads the rest. `quality` is the JPEG
and WebP quality; PNG is lossless, so it becomes the compression level. PNG and
WebP keep transparency, everything else — GIF included — lands as JPEG. A
document gets no variants at all.

The files sit beside the original as `<stem>.<variant>.<ext>`, so a rename
never touches the disk and nothing has to be kept in sync.

## Serving

```
HTTP/1.1 200 OK
Content-Type: image/png
Content-Disposition: inline; filename="foto.png"; filename*=UTF-8''foto.png
X-Content-Type-Options: nosniff
Content-Length: 2393
```

An image is `inline`; every other type is `attachment`, and `?download=1` turns
an image into an attachment too. `nosniff` is always there, so a browser never
re-interprets the bytes as something else. A file missing from disk, a refused
storage URI and an undeclared variant all answer 404 with no body.

## References

Another module records that it uses a file, and a delete then names the callers
instead of breaking them:

```php
$this->load->library('media/media_lib');

$result = $this->media_lib->add_reference($token, 'wiki', 'page', (string) $id);
// …and when the page goes away:
$this->media_lib->remove_reference($token, 'wiki', 'page', (string) $id);
```

`delete` answers `409` while a reference exists; `force` deletes the file and
its references together. Each listing row carries `referenced` and
`references: [{module, total}]`.

## Quota

`media_quota_bytes` is a `scope => bytes` map; `0` or an absent scope means no
limit. The check is one `SUM(size_bytes)` on the scope before anything is
written, which is cheap enough to keep. It is a per-scope total, not a
per-folder one, and it does not survive a manual copy into the storage root.

## A note on the document root

`/media/…` is the route prefix, and the scaffold ships a `public/media/`
directory for public uploads. A web server that skips the front controller for
existing paths — nginx `try_files`, Apache `!-d` — answers that directory
instead of the module. Either keep public uploads elsewhere, or alias the
prefix in the project:

```php
// application/config/routes.php
$route['library/api/files'] = 'media/api/files';
$route['library/api/files/(:any)'] = 'media/api/files/$1';
```

The fixture project of this release deletes the unused `public/media/` for the
same reason.

## What this module does not do

No video transcoding, no CDN of its own, no image editing in the browser and no
S3 storage. Variants are generated with GD on the request that stores the file:
a queue would be the next step, not a hidden one.

## Decisions

- The acceptance decision is taken on detected content, never on the extension:
  an extension is a claim, a MIME type is a measurement.
- The stored name, the directory and the URL token are three separate random
  values. None of them is derived from the caller's name, so renaming cannot
  move a file and a URL cannot be guessed.
- Variants are files beside the original, not rows: their path is a function of
  the original's, and a rename never invalidates them.
- A delete refuses while a reference exists, and says who. `force` exists for
  the operator, not for the routine flow.
- The three permissions go through the framework seam when it exists and fall
  back to a declared group/level gate when it does not, so the module works on
  2.5.2 and takes the RBAC module's answer once a project installs it.
- The quota is a `SUM` per scope and lives in the configuration, not in a
  table: it is the cheap version, and the README says what it does not cover.

## Running the tests

The suite boots the consumer project, so it needs one with the module
installed:

```bash
MGR_PROJECT_ROOT="$PWD" vendor/bin/phpunit -c vendor/ixaya/manager-module-media/phpunit.xml
vendor/bin/phpstan analyse -c vendor/ixaya/manager-module-media/phpstan.neon
```

Measured on PostgreSQL 19 (`pdo/pgsql`, `DB_LOCALE_CI=und-u-ks-level2`), PHP
8.3.32, PHPUnit 12.5.50, PHPStan 2.x level 5.
