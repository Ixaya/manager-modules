# ixaya/manager-module-sessions

Where am I signed in, and how do I close one of those. Every successful sign-in
becomes a row in `user_session`: the session it opened, the device it came from,
how the person proved who they are, and when it was last seen. That answers the
two questions a user actually asks — "which logins have happened" and "where am
I logged in" — and makes closing **one** device possible without closing the
others.

| | |
|---|---|
| package | `ixaya/manager-module-sessions`, `type: ixaya-manager-module` |
| module | `sessions` — the name its `module.json` declares |
| contract | `1` |
| framework | `manager: ^2.5` |
| tables | `user_session` (own), `ci_sessions` (read and deleted, never created here) |
| dependencies | `php ^8.3` — **no third-party package** |

## What is in here

| Path | What it is |
|---|---|
| `module.json` | the manifest: contract v1 fields and the `user_session` table |
| `config/sessions.php` | every setting, resolved from `SESSIONS_*` environment variables |
| `migrations/default/20261216000000_Sessions_user_session.php` | `user_session`, with its own `down()` |
| `models/User_session.php` | the rows: reads, the touch stamp, revocation, purge |
| `libraries/Sessions_lib.php` | the rules: record a sign-in, list, revoke one, revoke the others, purge |
| `libraries/Sessions_device.php` | user agent → "Chrome on macOS" / "Unknown browser" |
| `controllers/api/Sessions.php` | `/sessions/api/sessions…` |
| `controllers/Tools.php` | `sessions/tools/prune` |
| `hooks/Sessions_touch.php` | the `post_controller_constructor` hook that keeps `last_seen_at` fresh |
| `tests/` | the rules and the labels, run against a booted project |
| `LICENSE` | MIT, Copyright (c) 2026 Ixaya |

## Install

```bash
composer require ixaya/manager-module-sessions
```

The package **is** the module: `module.json` sits at the root of what Composer
installs, beside `controllers/`, and the name it declares is the module's. The
install lands in `vendor/`, which is not one of Manager's module locations, so
the project exposes it as one — the last segment of the path names the module:

```bash
ln -sfn ../../vendor/ixaya/manager-module-sessions application/modules/sessions
```

A `modules_locations` entry keyed on `vendor/ixaya/manager-module-sessions/`
does **not** work: the loader takes the module name from that last segment, so
such an entry is a module called `manager-module-sessions` and every
`sessions/…` library and route answers *"Unable to load the requested class"*.
Measured both ways; the link is what resolves.

`application/modules/` is a module location already, so no config file changes:
the link's target is relative to the directory the link lives in, and CI reads
the module there as `sessions`. Then create the table:

```bash
bin/cli_run.sh manager/tools/migrate
```

### Two project-side edits, both optional but both wanted

**1. The touch hook.** Without it, `last_seen_at` only advances when the user
opens the sessions screen; with it, any authenticated request stamps it (at most
once per minute per session). In `application/config/hooks.php`:

```php
$hook['post_controller_constructor'][] = [
	'class'    => 'Sessions_touch',
	'function' => 'handle',
	'filename' => 'Sessions_touch.php',
	'filepath' => 'modules/sessions/hooks/',
];
```

`filepath` is relative to `APPPATH` — CI prepends it. With the install link in
place that path resolves through `application/modules/sessions/` to
`vendor/ixaya/manager-module-sessions/hooks/`, so the entry above is the one to
use; there is nothing package-specific to write. A path that does not resolve is
a hook CI silently skips: no error, no expiry stamp.

**2. The session library.** The module's endpoints answer for the browser's own
session, so the project must have one: autoload it (`$autoload['libraries'] =
['session']`) or load it where the user signs in. The API controllers load it
themselves, so only the *sign-in* route and the hook depend on this.

Then, in the route that just authenticated the user, record the sign-in and
declare how:

```php
$this->load->library('sessions/sessions_lib');
$this->sessions_lib->record_login($user_id, 'password');   // or 'passkey', 'oidc', 'saml'
```

## The rules

**One row per session, not one row per request.** `ci_sessions` has no
`user_id`; finding a user's sessions there means unserializing every blob. The
module keeps its own row, keyed by the session id, and the session id never
leaves the server.

**A sign-in is recorded where it happens.** `record_login()` writes the row with
the method the route declares. If the project wires nothing, the touch hook
still creates the row on the first authenticated request of the session, and it
says `sessions_default_auth_method` (`password` by default) — which is only true
for a password sign-in. A passkey or SSO route must call `record_login()` with
its own method.

**Revocation deletes the session, and then marks the row.** Marking
`user_session.revoked_at` alone changes a screen, not a login: the browser keeps
its cookie and stays signed in. `revoke()` deletes the row from `ci_sessions`
(what actually ends the session) and stamps `revoked_at` in one transaction.

**The session doing the request cannot revoke itself.** It is refused — signing
out is what ends it, and a screen that offers it lies about what happens.

**`last_seen_at` costs at most one write per minute per session.** The session
itself remembers when it last stamped (`sessions_touched_at`), so the common
request reads and writes nothing.

**A session idle past `sessions_expiration` is dead.** CI's own GC drops it from
`ci_sessions` too. The list shows only rows seen inside that window, so a screen
never claims a device is connected when it is not.

**The label is short and honest.** `Sessions_device` recognizes Edge, Opera,
Samsung Internet, Chrome, Firefox and Safari on iPhone, iPad, Android, Windows,
ChromeOS, macOS and Linux. Anything else is `Unknown browser`, and the raw user
agent travels beside it — the caller decides whether to show it in a tooltip.

**No geolocation.** The IP is stored and shown as-is. Country, if a project wants
one, comes from a local table; the module never sends a user's IP to a third
party to draw a flag.

## Configuration

Nothing secret lives in the repository: every value comes from the environment,
like the rest of the framework. A project overrides any of it by shipping its own
`application/config/sessions.php`.

| Variable | Default | Meaning |
|---|---|---|
| `SESSIONS_TABLE` | `ci_sessions` | the table the database session driver writes |
| `SESSIONS_DEFAULT_AUTH_METHOD` | `password` | what a row says when no route declared its method |
| `SESSIONS_TOUCH_INTERVAL` | `60` | seconds between two `last_seen_at` stamps of one session |
| `SESSIONS_EXPIRATION` | `CF_SESS_EXPIRATION` (`7200`) | a session idle this long is dead |
| `SESSIONS_HISTORY_RETENTION_DAYS` | `90` | how long a closed sign-in stays in the history |
| `SESSIONS_HISTORY_LIMIT` | `20` | rows `history` returns when the caller asks for none (max 100) |
| `SESSIONS_ADMIN_LEVEL` | `LEVEL_ADMIN` (`10`) | group level that may read another user's sessions |

## API

Every endpoint answers for the **browser session** (`auth_override = 'none'` plus
an explicit session check), not for an `X-API-KEY`: the subject is "this session",
which only the session cookie can identify. No session → `401`.

| Endpoint | Verb | What it does |
|---|---|---|
| `/sessions/api/sessions` | GET | the caller's open sessions, most recent activity first |
| `/sessions/api/sessions/history?limit=20` | GET | the caller's latest sign-ins, newest first |
| `/sessions/api/sessions/revoke` | POST | closes one session (`id`) |
| `/sessions/api/sessions/revoke_others` | POST | closes every session of the caller except this one |
| `/sessions/api/sessions/user?id=N` | GET | another user's open sessions, `SESSIONS_ADMIN_LEVEL` required |

```json
{
	"status": 1,
	"response": {
		"sessions": [
			{
				"id": 41,
				"ip": "203.0.113.7",
				"user_agent": "Mozilla/5.0 (Macintosh; …) Chrome/131.0.0.0 Safari/537.36",
				"device_label": "Chrome on macOS",
				"auth_method": "password",
				"created_at": "2026-12-15 09:14:02",
				"last_seen_at": "2026-12-15 09:31:44",
				"revoked_at": null,
				"current": true
			}
		],
		"total": 1
	}
}
```

- `current` is on the list only: exactly one row carries `true`, and a row that
  belongs to somebody else is never `current`.
- The history returns the same fields **without** `current` — a past sign-in is
  not "this session" — and includes closed ones (`revoked_at` set).
- `revoke` answers `400` with one message for its three refusals: this session,
  not yours, already closed. A caller that needs to tell them apart can read the
  session's own `current` flag from the list first.
- `revoke_others` answers `response.closed` (how many it closed; `0` when there
  was nothing else).
- `user` answers `403` below the configured level, `400` without `id`.
- `status` is `1`/`0` and always agrees with the HTTP code.

## The purge

```bash
bin/cli_run.sh sessions/tools/prune
```

Two rules, one line of output each. **Closed** rows (`revoked_at` set) older than
`SESSIONS_HISTORY_RETENTION_DAYS` go; **open** rows not seen since
`SESSIONS_EXPIRATION` go. A live session is never touched, and the command exits
non-zero when a query fails — what a cron wrapper reads. A nightly job is enough:

```cron
15 3 * * * cd /var/www/html && bash bin/cli_run.sh sessions/tools/prune
```

## What this module does not do

It does not send mail on a new sign-in, it does not geolocate, and it does not
impersonate. It does not read `login_attempt` (the `admin` module owns failed
attempts) and it does not issue API keys. It never creates `ci_sessions` rows:
that table belongs to the framework's session driver.

## Tests

The suite needs a project that has the module installed — the framework boots
there and the database is that project's test database:

```bash
MGR_PROJECT_ROOT="$PWD" vendor/bin/phpunit -c vendor/ixaya/manager-module-sessions/phpunit.xml
MGR_PROJECT_ROOT="$PWD" vendor/bin/phpstan analyse -c vendor/ixaya/manager-module-sessions/phpstan.neon
```

Both were measured green on PHP 8.3.32, PHPUnit 12.5.48, PHPStan 2.x and
MariaDB 11.4.4 (`pdo/mysql`): `OK (14 tests, 78 assertions)` and `[OK] No
errors`, with `php-cs-fixer` reporting 0 of 11 files to fix. The same suite is
green on PostgreSQL 19 through the native `postgre` driver, and `migrate`
creates the table there too.

Re-measured for 0.2.0, with the module at the root of the package, on PHP 8.3.32
and PostgreSQL 19: same `OK (14 tests, 78 assertions)` and `[OK] No errors`,
with `migrate` discovering the module through the install link.

## Engines and the session driver

The module's own DDL goes through `MGR_Migration_builder`, so `user_session` is
the same table on MariaDB, MySQL and PostgreSQL (a `TIMESTAMPTZ` there instead
of `TIMESTAMP`).

What it cannot fix is the framework's own `ci_sessions`: `Manager_session`
declares `data` as `MgrFieldType::Blob`, which is `BYTEA` on PostgreSQL, while
`Session_database_driver` writes base64 in a text-shaped column whenever the
platform is `postgre` or `pdo_pgsql`. Measured on PostgreSQL 19: the sign-in
succeeds and the next request dies with *"session_start(): Failed to decode
session object. Session has been destroyed"*.

So on PostgreSQL, run the project with `CF_SESS_DRIVER=files` (or `redis`) until
that migration is corrected; on MariaDB/MySQL the `database` driver is fine.
This module never writes `ci_sessions` itself — it only deletes a row when a
session is revoked — so it behaves the same either way.

## Where this module is written

`sessions` is developed in the modules monorepo, in `packages/sessions` of
[Ixaya/manager-modules](https://github.com/Ixaya/manager-modules). This
repository is a mirror generated by that repository's split: a commit made here
is lost on the next release. Issues and code live in the monorepo.
