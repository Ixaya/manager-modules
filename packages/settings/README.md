# ixaya/manager-module-settings

System configuration that lives in the database instead of in files and
environment variables, so an administrator changes it from the panel and a
module reads it from code. Five layers, one documented precedence, five typed
values, masked secrets and an audit row for every change.

| | |
|---|---|
| package | `ixaya/manager-module-settings`, `type: ixaya-manager-module` |
| module | `settings` — the name its `module.json` declares |
| contract | `1` |
| framework | `manager: ^2.5` |
| tables | `settings_value`, `settings_audit` (prefix `settings_`) |
| dependencies | `php ^8.3` — **no third-party package**; the cipher is OpenSSL's |

## What is in here

| Path | What it is |
|---|---|
| `module.json` | the manifest: contract v1 fields and the `settings_` table prefix |
| `config/settings.php` | every setting of the module itself, resolved from `SETTINGS_*` env vars |
| `migrations/default/20261216233000_Settings_create.php` | both tables, with their own `down()` |
| `models/Setting_value.php` | the rows: one per (scope, scope_key, key) |
| `models/Setting_audit.php` | the trail and its retention |
| `libraries/Settings_lib.php` | resolution, typed reads, writes, audit |
| `libraries/Settings_crypto.php` | AES-256-GCM over the framework's own key |
| `libraries/Settings_access.php` | who reads, who writes which scope |
| `libraries/Settings_schema.php` | the scopes, the types and the audit mask |
| `controllers/api/Settings.php` | `/settings/api/settings…` |
| `controllers/Tools.php` | `settings/tools/explain`, `settings/tools/prune_audit` |
| `language/{english,spanish}/settings_lang.php` | every message, both languages |
| `tests/` | the resolution order, the types, the secret rule and the RBAC |
| `phpunit.xml`, `phpstan.neon` | the module's own gates |
| `composer.json`, `README.md`, `LICENSE` | package metadata, this page, MIT licence |

## Install

```bash
composer require ixaya/manager-module-settings
```

The package root is the module root: `module.json` sits beside `controllers/`.
`vendor/` is not one of MX's module locations, and a module answers to its own
name inside a location — the loader builds `settings/libraries/…` — so the
package directory (`manager-module-settings`) does not serve it. Install is one
link:

```bash
ln -s ../../vendor/ixaya/manager-module-settings application/modules/settings
```

One link, two readers: the loader and the router look for a directory named
`settings` inside a module location, and the migration runner globs
`location . '*'` for directories that carry `migrations/<connection>/`. The
link is both. Then create the tables:

```bash
bin/cli_run.sh manager/tools/migrate   # settings -> 20261216233000
bin/cli_run.sh manager/tools/plan      # modules:settings:default, pending 0
```

Measured on PostgreSQL 19 with `ixaya/manager` 2.5.x: with the link the suite is
`Tests: 42, Assertions: 169, Skipped: 4.` and `plan` prints
`modules:settings:default current:20261216233000 latest:20261216233000`. Without
it — and equally with a `modules_locations` entry naming the package root —
`plan` has no `settings` line at all and the loader dies with
`Unable to load the requested class: Settings_lib`. The entry is not a
substitute for the link.

**Upgrading from 0.1.x.** The module used to live in a `settings/` directory one
level below the package root, and the project registered the package root
through `modules_locations`. That shape is gone: an
`application/modules/settings` link that pointed at `<package>/settings` must
point at the package root, and the `modules_locations` entry is retired.

### About "enabling" the module

No published 2.5.x tag ships a module command: `manager/tools` in 2.5.0, 2.5.1
and 2.5.2 has no `modules enable`, no `modules [list|verify]` and no
`MGR_Module_lib` (`git grep` over the three tags returns nothing). Activation is
therefore the two project-side facts above and nothing else: the
`application/modules/settings` link (so the loader and the router see the module)
and `migrate` (so the tables exist).

The contract v1 registry — `application/config/modules.php`, `modules list`,
`modules verify settings` — exists in the framework tree past the 2.5.0 tag and
arrives with the release that carries it. On such a release, listing the module
in `application/config/modules.php` becomes the third step and this manifest is
what `modules verify` reads. On a 2.5.x install those commands are absent; do
not document or run them there.

Two project-side edits are optional:

**1. Secrets the project keeps in a file or the environment.** A key stored with
type `secret` is masked wherever it lives, but a key that only the file or
environment layer defines has no stored type to say so. List those keys so they
are masked too — exact names, or a prefix ending in `*`. The list masks that key
in every response body **and in both audit trails**, whatever its stored type
(it is the same predicate), so a `string` key that holds a credential is covered
as well:

```php
// application/config/settings.php
$config['settings_secret_keys'] = ['smtp.password', 'payments.*'];
```

**2. The file layer.** Values that still belong in a file go into an array item
the module reads:

```php
// application/config/settings.php
$config['settings_file_values'] = [
	'mail.from' => 'no-reply@example.com',
	'cron.batch_size' => 250,
];
```

That file also overrides any of the module's own `settings_*` items: the module
reads its defaults with the module named and the project's cascade afterwards,
so the project wins regardless of which module is dispatching the request.

## How a key resolves

Five layers, first one that defines the key wins:

```
user  >  module  >  global  >  file  >  environment
```

| Layer | Where it lives | Read by | Written by |
|---|---|---|---|
| `user` | `settings_value` row, `scope = user`, `scope_key = <user id>` | `get(key, user_id: …)` | the user themself, or server-side code |
| `module` | `settings_value` row, `scope = module`, `scope_key = <module name>` | `get(key, module: …)` | admin, or server-side code |
| `global` | `settings_value` row, `scope = global`, `scope_key = ''` | `get(key)` | admin, or server-side code |
| `file` | `$config['settings_file_values']` in the project | always | the project's deploy |
| `environment` | `SETTINGS_<KEY>` with dots, dashes and any other run of non-alphanumerics as `_` | always | the process environment |

`explain()` (and `GET /settings/api/settings/explain`) prints all five layers
for a key, in that order, and names the winner — which is what a support call
needs instead of a guess:

```json
{
	"key": "mail.from",
	"winner": "module",
	"layers": [
		{ "layer": "user", "source": "database", "defined": false, "type": null, "value": null },
		{ "layer": "module", "source": "database", "defined": true, "type": "string", "value": "wiki-noreply@example.test" },
		{ "layer": "global", "source": "database", "defined": true, "type": "string", "value": "no-reply@example.test" },
		{ "layer": "file", "source": "file", "defined": true, "type": "string", "value": "file@example.test" },
		{ "layer": "environment", "source": "environment", "defined": false, "type": null, "value": null }
	]
}
```

A blank value in `.env` means "not set": `mgr_env()` resolves it to null, so the
environment layer has no way to hold an empty string. An empty string is a
value the file and database layers can carry.

## From code

```php
$this->load->library('settings/settings_lib');

// typed reads: the layer that wins is cast to the type you ask for
$from     = $this->settings_lib->get('mail.from', 'no-reply@example.test');
$port     = $this->settings_lib->int('mail.port', 587);
$enabled  = $this->settings_lib->bool('features.new_panel', false);
$limits   = $this->settings_lib->json('api.limits', ['per_minute' => 60]);
$password = $this->settings_lib->secret('smtp.password');          // server-side only

// scoped reads
$rows = $this->settings_lib->int('panel.rows_per_page', 25, user_id: $user_id);
$rows = $this->settings_lib->get('wiki.namespace', null, module: 'wiki');

// why?
$trace = $this->settings_lib->explain('mail.from', $user_id, 'wiki');

// writes and removals, audited together with the change
$this->settings_lib->set('mail.from', 'no-reply@example.test', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL);
$this->settings_lib->set('panel.rows_per_page', 50, Settings_schema::TYPE_INT, Settings_schema::SCOPE_USER, $user_id);
$this->settings_lib->forget('mail.from', Settings_schema::SCOPE_GLOBAL);
```

`get()` returns the value as its declared type: an integer row comes back as an
`int`, a JSON row as an array, a secret as its plaintext. The typed getters cast
whatever wins — an environment string `"587"` becomes `587` with `int()` — and
fall back to the default with an error in the log when the value does not fit.

## Types

| Type | Stored as | `get()` returns | Refused when |
|---|---|---|---|
| `string` | text, as given | `string` | the value is not a scalar |
| `int` | canonical decimal text | `int` | not an integer or an integer string |
| `bool` | `1` / `0` | `bool` | not `true/false`, `1/0`, `yes/no`, `on/off` |
| `json` | `json_encode()`d | array | not an array, an object or valid JSON |
| `secret` | `base64("v1" \| iv \| tag \| ciphertext)` | `string` (plaintext) | anything non-scalar; or no key configured |

A key keeps the type it was stored with: writing it with another type is
refused (`settings_error_type_mismatch`) instead of silently reinterpreting what
every reader already expects. Delete the value first to change its type.

## Secrets

- **Encrypted at rest** with AES-256-GCM. The material is the framework's own
  `encryption_key` (config.php), i.e. the binary value of `CF_ENCRYPTION_KEY`,
  the key `php public/index.php manager/tools/generate_enc_key` prints; 32 bytes
  are derived from it with HKDF, so an `aes-128` project and an `aes-256` one
  both work without re-encoding anything. GCM authenticates the ciphertext: a
  row edited in the database fails to decrypt (`settings_error_decrypt_failed`)
  instead of returning a different value.
- **Never in a response body.** The API reports `defined: true` and no value;
  so does `explain()`, and so does the list. There is no endpoint that returns
  the plaintext — code reads it with `secret()`, on the server.
- **Never in the audit trail.** A secret's old and new value are stored as
  `********`, and so is any key listed in `settings_secret_keys` whatever its
  stored type; the trail is not a second copy of the secret. Both trails (this
  module's table and the `settings.changed` event) go through the same masking
  predicate as a response body.
- **Refused without a key.** With no `CF_ENCRYPTION_KEY` the module refuses to
  store a secret (`settings_error_no_encryption_key`) rather than falling back
  to plaintext.
- **Mask a key that lives outside the database** with
  `$config['settings_secret_keys']` — see *Install*.

## API

Every endpoint needs a valid `X-API-KEY` (the framework's REST default): the
actor is the key's user, and server-side code uses the library instead.

| Endpoint | Verb | What it does |
|---|---|---|
| `/settings/api/settings?module=&scope=` | GET | every stored value the caller may see: global, that module's, their own |
| `/settings/api/settings/show?key=&module=` | GET | one key, resolved through the five layers |
| `/settings/api/settings/explain?key=&module=` | GET | the five layers and the winner |
| `/settings/api/settings/set` | POST | writes one value (`key`, `value`, `type`, `scope`, `module`) |
| `/settings/api/settings/delete` | POST | removes one stored value (`key`, `scope`, `module`) |

```json
{
	"status": 1,
	"response": {
		"key": "smtp.password",
		"type": "secret",
		"defined": true,
		"source": "database",
		"value": null
	}
}
```

- `status` is `1`/`0` and always agrees with the HTTP code.
- `scope` defaults to `user`: a panel that writes without saying where writes
  the caller's own value. `global` and `module` need the permission below.
- Reading a key no layer defines is `404` (`settings_error_not_found`).
- Errors carry the module's translated message: `400` for a bad key, type or
  value; `403` for a refused scope; `500` for a storage or decrypt failure.

## Who may write what

Two rules, in this order:

1. **The project's own RBAC**, when it names a permission and installs a
   checker:

   ```php
   // application/config/settings.php
   $config['settings_permissions']['write_global'] = 'settings.manage';
   $config['settings_permission_checker'] = static fn (int $user_id, string $permission): bool =>
       $rbac->can($user_id, $permission);
   ```

   Named permission + checker wins over any group level, in both directions.

2. **The group level**, otherwise: writing a user's own values needs only a
   signed-in user; writing `module` and `global` values needs
   `settings_admin_level` (`LEVEL_ADMIN`, 10, by default).

Independent of both: a user writes **only their own** `user` rows (the owner is
taken from the actor, never from the request), and actor `0` is server-side
code — a cron, a seed, an operator's script — which may write any scope and is
recorded as `0` in the trail. An HTTP caller is never treated as actor `0`.

## The audit trail

Every write and every deletion is recorded — who, when, the old value and the
new one — in the same transaction as the change, so a change nobody can trace is
rolled back. The trail itself is [ixaya/manager-module-audit's][audit] when the
project installed it, and this module's own `settings_audit` table otherwise:

| `settings_audit_target` | Where the change is recorded |
|---|---|
| `auto` (default) | the audit module when it is installed and its tables migrated, `settings_audit` otherwise |
| `own` | always `settings_audit` |
| `module` | only the audit module; a write whose change cannot be recorded fails |

With the audit module present each change is one event — `settings.changed` or
`settings.deleted`, `entity_type` `setting`, `entity_id` `<scope>/<key>`, the
actor as `user_id`, and `before`/`after` holding the masked value:

```
 action           | entity_id            | user_id | auth_method | after
------------------+----------------------+---------+-------------+--------------------------------
 settings.changed | global/smtp.password |     129 | api_key     | {"value":"********"}
 settings.changed | global/mail.from     |     129 | api_key     | {"value":"no-reply@example.test"}
```

Our own table keeps the same four facts (`key`, `scope`, `scope_key`,
`actor_id`, `old_value`, `new_value`, `changed_at`). Either way a secret's old
and new value are `********`: the trail is not a second copy of the secret, and
neither is a response body.

```bash
bin/cli_run.sh settings/tools/prune_audit          # the configured retention window
bin/cli_run.sh settings/tools/prune_audit 30       # or 30 days
bin/cli_run.sh settings/tools/explain mail.from    # why is this key what it is
```

`settings_audit_retention_days` (`SETTINGS_AUDIT_RETENTION_DAYS`, default 365)
is what `prune_audit` applies, and it only touches this module's own table — the
audit module has its own `audit/tools/purge`. A nightly job is enough:

```cron
40 3 * * * cd /var/www/html && bash bin/cli_run.sh settings/tools/prune_audit
```

[audit]: https://github.com/Ixaya/manager-module-audit

## Configuration

Nothing secret lives in the repository: every value comes from the environment,
like the rest of the framework. A project overrides any of it by shipping its own
`application/config/settings.php`.

| Variable | Default | Meaning |
|---|---|---|
| `SETTINGS_ENV_PREFIX` | `SETTINGS_` | prefix of the environment layer |
| `SETTINGS_LANGUAGE` | *(framework language)* | `english` or `spanish` for the module's messages |
| `SETTINGS_KEY_MAX_LENGTH` | `128` | longest key accepted |
| `SETTINGS_READ_LEVEL` | `0` | group level allowed to read at all |
| `SETTINGS_ADMIN_LEVEL` | `LEVEL_ADMIN` (`10`) | group level allowed to write `module`/`global` |
| `SETTINGS_READ_PERMISSION` | *(empty)* | permission name for `read`, needs the checker |
| `SETTINGS_WRITE_OWN_PERMISSION` | *(empty)* | permission name for a user's own values |
| `SETTINGS_WRITE_MODULE_PERMISSION` | *(empty)* | permission name for `module` values |
| `SETTINGS_WRITE_GLOBAL_PERMISSION` | *(empty)* | permission name for `global` values |
| `SETTINGS_AUDIT_RETENTION_DAYS` | `365` | days a trail row stays |
| `SETTINGS_AUDIT_TARGET` | `auto` | `auto`, `own` or `module` — where a change is recorded |

Keys are `[A-Za-z0-9][A-Za-z0-9._-]*` and at most `settings_key_max_length` long;
`mail.from`, `panel.rows_per_page` and `payments.stripe.key` are all valid.

## Engines

The DDL goes through `MGR_Migration_builder`, so both tables are the same on
MariaDB, MySQL and PostgreSQL (a `TIMESTAMPTZ` there instead of `TIMESTAMP`).
Measured on PostgreSQL 19 (`DB_DRIVER=pdo/pgsql`, `DB_LOCALE_CI=und-u-ks-level2`):
migrate, the 42-test suite, the reverse drill with rows present, and the HTTP
acceptance run below.

`settings_value.scope_key` is `''` for the global scope and never NULL, so the
unique index `(scope, scope_key, key)` holds one row per key per owner on every
engine — a NULL would let duplicates through on PostgreSQL and MySQL alike.

## Why not the framework's `manager_option`

`manager_option` is a single `varchar(254)` value with no scope, no type, no
secret handling and no trail, and it belongs to the framework's own module. This
module needs all four, so it owns its two tables and leaves `manager_option`
alone.

## Tests

The suite needs a project that has the module installed — the framework boots
there and the database is that project's test database:

```bash
MGR_PROJECT_ROOT="$PWD" vendor/bin/phpunit -c vendor/ixaya/manager-module-settings/phpunit.xml
MGR_PROJECT_ROOT="$PWD" vendor/bin/phpstan analyse -c vendor/ixaya/manager-module-settings/phpstan.neon
```

The same commands run from the package itself (`cd vendor/ixaya/manager-module-settings
&& MGR_PROJECT_ROOT="<project>" vendor/bin/phpunit -c phpunit.xml`), because
`bootstrap` and `<directory>` resolve against the config file's own directory.

Measured green on PHP 8.3.32, PHPUnit 12.5.48, PHPStan 2.x, php-cs-fixer 3.95
and PostgreSQL 19. In a project with `ixaya/manager-module-audit` installed:
`Tests: 42, Assertions: 188, Skipped: 1.` — the skip is the "no audit package"
case itself. In a project without it: `Tests: 42, Assertions: 169, Skipped: 4.`
— the four audit-module cases skip and the own-table fallback runs. PHPStan is
`[OK] No errors` and php-cs-fixer reports `0 of 21 files that can be fixed` in
both.

What the four criteria of the card are measured by:

| Criterion | Test |
|---|---|
| precedence with the five levels at once, showing what wins | `Settings_resolutionTest::test_all_five_layers_planted_at_once_let_the_user_win` and `…removing_layers_one_by_one_hands_the_key_down_the_chain` |
| a secret in no API body (the body is searched, not eyeballed) | `Settings_apiTest::test_no_response_body_carries_a_stored_secret_in_clear` (and the HTTP run) |
| a user without the permission does not write global | `Settings_accessTest::test_a_member_without_the_permission_cannot_write_global` (and the HTTP run: `403`) |
| every change leaves who, when, old and new | `Settings_writeTest::test_a_write_records_its_actor_and_both_values`, `test_deleting_records_who_removed_which_value`, `test_a_secret_is_encrypted_at_rest_and_masked_in_the_trail`, `test_a_key_the_project_declares_secret_is_masked_in_the_own_trail_even_as_a_string`; `Settings_auditModuleTest` proves both trails |

## What this module does not do

It does not edit configuration files on disk (the database is the store; the
file and environment layers are read-only), it does not version configuration or
roll back a key to an older value, and it does not ship a panel — the visual
editor belongs to the template, which talks to the API above.

## Where this module is written

`settings` is developed in the modules monorepo, in `packages/settings` of
[Ixaya/manager-modules](https://github.com/Ixaya/manager-modules). This
repository is a mirror generated by that repository's split: a commit made here
is lost on the next release. Issues and code live in the monorepo.
