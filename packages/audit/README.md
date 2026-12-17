# ixaya/manager-module-audit

An audit trail for [Ixaya Manager](https://github.com/Ixaya/Manager): one
append-only row per action, saying who did it, from where, on what, when, with
what result, and — when the caller has it — what the data looked like before
and after.

| | |
|---|---|
| package | `ixaya/manager-module-audit`, `type: ixaya-manager-module` |
| module | `audit` — the name its `module.json` declares |
| contract | `1` |
| framework | `manager: ^2.5` |
| tables | `audit_event` |
| dependencies | none beyond `php ^8.3` |

## What is in here

| Path | What it is |
|---|---|
| `module.json` | the manifest: contract v1 fields and the table the module owns |
| `config/audit.php` | the shipped defaults — permissions, chain, purge, paging |
| `migrations/default/20261216234500_Audit_audit_event.php` | `audit_event` and the four indexes the filters use |
| `models/Audit_event.php` | reads, and a write surface that refuses to change a row |
| `libraries/Audit_events.php` | the event contract (`Audit_events::record()`) |
| `libraries/Audit_recorder.php` | validates an event, resolves the request's actor, writes one row |
| `libraries/Audit_lib.php` | filters, paging, export, chain verification, purge |
| `libraries/Audit_access.php` | who may read and who may purge |
| `libraries/Audit_chain.php` | the seal one entry carries |
| `libraries/Audit_export.php` | JSON and CSV of the same rows |
| `libraries/Audit_config.php` | the module defaults with the project's file on top |
| `controllers/api/Events.php` | `GET index`, `GET export`, `GET verify`, `POST purge` |
| `controllers/Tools.php` | CLI: `verify` and `purge` |
| `tests/` | the suite: the contract, append-only, export, permission, chain |
| `LICENSE` | MIT, Copyright (c) 2026 Ixaya |

The framework's base model declares a `$save_history` property and implements
nothing behind it; this module is that idea done properly, for every module
instead of one table at a time.

## Installing it in a project

```bash
composer require ixaya/manager-module-audit
```

The package **is** the module: `module.json` sits at the root of what Composer
installs, beside `controllers/`, and the name it declares is the module's. The
install lands in `vendor/`, which is not one of Manager's module locations, so
the project exposes it as one — the last segment of the path names the module:

```bash
ln -sfn ../../vendor/ixaya/manager-module-audit application/modules/audit
```

A `modules_locations` entry keyed on `vendor/ixaya/manager-module-audit/` does
**not** work: the loader takes the module name from that last segment, so such
an entry is a module called `manager-module-audit` and every `audit/…` library
answers *"Unable to load the requested class"*. Measured both ways; the link is
what resolves. `application/modules/` is a module location already, so no config
file changes: the link's target is relative to the directory the link lives in,
and CI reads the module there as `audit`.

Then enable it — the framework's module registry reads
`application/config/modules.php`:

```php
$config['modules_registry'] = true;

$config['modules'] = [
	'audit' => ['enabled' => true],
	// …the modules the project already had, `manager` included
];
```

and register the registry hook in `application/config/hooks.php`:

```php
$hook['post_controller_constructor'][] = [
	'class'    => 'MGR_Bootstrap',
	'function' => 'modules',
	'filename' => 'MGR_Bootstrap.php',
	'filepath' => APPMGRPATH . 'hooks/',
];
```

There is no `modules enable` command in this release: `manager/tools modules`
implements `list` and `verify` only, and the config entry above is the documented
way to enable a module. Prove the install and create the table:

```bash
bin/cli_run.sh manager/tools modules list      # audit  0.2.0  contract 1  enabled
bin/cli_run.sh manager/tools modules verify audit
bin/cli_run.sh manager/tools migrate           # modules:audit:default -> 20261216234500
```

Nothing routes and no table is created until the registry is on and the module
is listed — that is contract v1's rule R1, not this module's choice.

## Recording an action

```php
$this->load->library('audit/audit_events');

Audit_events::record([
	'action'      => 'invoice.created',
	'entity_type' => 'invoice',
	'entity_id'   => $invoice_id,
	'after'       => $row,
]);
```

Every key is optional except `action`:

| Key | Meaning |
|---|---|
| `action` | `domain.verb` in lowercase, dot-separated, ≤ 100 characters — `invoice.created`, `user.password_reset` |
| `entity_type` | what kind of thing it happened to, ≤ 100 characters |
| `entity_id` | which one, ≤ 191 characters (an integer is accepted) |
| `result` | `success` (default), `failure` or `denied` |
| `before` / `after` | arrays, stored as JSON |
| `context` | an array of anything else worth keeping |
| `user_id` | overrides the actor (the request's own user is the default) |
| `actor_label` | overrides the identity snapshot |
| `auth_method` | `password`, `passkey`, `oidc`, `saml`, `api_key`, `system`, `none` |

The who, where and how come from the request, not the caller: the actor is the
user the framework resolved for this request — the key's user on an
`X-API-KEY` call (`MGR_Rest_Controller::$user_id`, which is protected, so the
module reads it reflectively) and otherwise the session's — while `ip` and
`user_agent` come from the input class and `auth_method` is `api_key` for a
key-identified call, `session['sessions_auth_method']` when the sessions module
recorded it, and `none` otherwise. `occurred_at` is always the server's clock —
a caller cannot backdate an entry.

`actor_label` is an identity snapshot of the row's **own** user: it is the
signed-in identity only when the row names that same user, and `null` when the
row is about somebody else (an admin acting on another account) or when a key
identified the caller — a key carries no session identity. Pass `actor_label`
explicitly to keep a snapshot the request cannot provide.

`record()` returns the new row's id (`int` or `string`, per the driver's fetch
type), or `null` when the entry was not written.

## What it does not do: change history

`audit_event` is a record, not a working table:

- `Audit_event::update()`, `update_where()`, `delete()` and `delete_where()`
  throw `RuntimeException` — the base model's four write paths are closed.
- The API declares no action that changes an entry; `POST
  /audit/api/events/update` is a 405, not a quietly missing feature.
- Deleting a **user** does not delete their entries: there is no foreign key to
  `user`, and `actor_label` keeps the identity the row was written with.

A raw statement through the connection (`$db->query('UPDATE audit_event …')`) is
outside the module's reach — a database user with write access can always
rewrite a table. What the module offers against that is the seal below: a
rewritten row stops verifying.

### The purge

The one deletion is explicit, in three senses:

1. it needs the `audit.purge` permission, which is not implied by
   `audit.view`;
2. it needs `audit_purge_enabled = true` in the config;
3. it records itself — `audit_event` gets an `audit.purged` row carrying the
   cutoff and how many rows went.

It deletes in chunks (`audit_purge_chunk`, 1000 rows per `DELETE`) so a long
purge does not hold one transaction open, and a project that schedules it can
call the library directly:

```php
get_instance()->load->library('audit/audit_lib');
get_instance()->audit_lib->purge_older_than('2025-01-01');   // no user, unattended
```

## Reading it

```
GET /audit/api/events?user_id=7&action=invoice.created&entity_type=invoice
                    &entity_id=42&result=success&from=2026-01-01&to=2026-01-31
                    &page=2&limit=50
```

`from`/`to` accept `Y-m-d` or `Y-m-d H:i:s`; a bare `from` is the start of that
day and a bare `to` is its last second. `limit` is clamped to
`audit_max_limit` (200). The answer is newest first, with `total`, `page`,
`limit` and `pages`.

```
GET /audit/api/events/export?…&format=json|csv
```

The export takes the same filters and returns **the same rows in the same
order**, as a file (`Content-Disposition: attachment`) capped at
`audit_export_max_rows` (10 000) so one request cannot pull an unbounded table
into memory. JSON keeps `before`/`after`/`context` as nested documents; CSV
writes them as their own JSON text in their cell, which is what a spreadsheet
can carry.

## Who may read it

`audit.view` and `audit.purge` are this module's own permissions, and **the
default is deny** — being an administrator grants neither:

```php
// application/config/audit.php
$config['audit_abilities'] = [
	'audit.view'  => ['groups' => ['auditors'], 'level' => null],
	'audit.purge' => ['groups' => [], 'level' => null],
];
```

A rule is a group name, a group level, or both (either one passes). When a
project also installs `ixaya/manager-module-rbac`, it can hand the decision to
that catalogue through its own two-line bridge class and the two lists above
stop being consulted:

```php
$config['audit_ability_resolver'] = ['Rbac_bridge', 'can'];   // the project's own class
```

The callable receives `(string $ability, int $user_id)` and returns `bool`; a
resolver that throws is a denial, and it is logged.

A project's `application/config/audit.php` **replaces** the module's own file
for the keys it sets — the module reads both, defaults first, then the project.
The framework's module-scoped lookup on its own would never see the project's
file, which is why `Audit_config` reads it explicitly.

Both a browser session and an API key identify the caller. The controller uses
`auth_override = 'allow'` for that reason: `'none'` skips the key lookup
entirely, so a key-authenticated call would look anonymous.

## The seal, and what it costs

Each row carries `hash = sha256(payload)` where the payload is the row's own
columns — `prev_hash` included — serialised in a fixed order with
length-prefixed values, and `prev_hash` is the hash of the row before it. Rewrite
a column of a sealed row and it no longer hashes to what is stored; reorder or
delete one and the link to the next row no longer matches.

```
GET /audit/api/events/verify        (needs audit.view)
bin/cli_run.sh audit/tools/verify   (raw JSON, exit 1 when it does not hold)
```

```json
{"ok":true,"sealed":true,"checked":1204,"first_id":1,"last_id":1204,
 "broken_at":null,"reason":null,"anchor_prev_hash":null}
```

`reason` is `hash` (the entry's own columns changed), `link` (the previous
entry's hash is not what this one recorded) or `unsealed` (a row was written
while the chain was off). The first row checked is the anchor: after a purge its
`prev_hash` names an entry that no longer exists, and no surviving row could
prove otherwise, so it is reported in `anchor_prev_hash` instead of as a break.

What it costs, honestly:

- **One extra SELECT per event** — reading the newest `hash` before inserting.
- **Verification is linear**: `verify` reads the whole history in chunks of
  `audit_verify_chunk` (500). On a million rows that is a million hashes; run it
  as a scheduled job, not on the request that serves a page.
- **The chain does not stop concurrent writers.** Two inserts interleaved
  between "read the last hash" and "insert" can both name the same
  `prev_hash`, and `verify` then reports a `link` break at the second one. The
  module reads and writes without a lock on purpose — a lock per event would
  serialise every write in the application. Projects whose audit volume is
  concurrent enough to matter should serialise the writers themselves, or treat
  a reported break as "check the log around this id" rather than as tampering.
- **`audit_chain = false`** stores no hashes: cheaper, and then nothing above
  holds. `verify` says `sealed: false` instead of pretending.

It detects modification of stored rows. It is not a signature: a database
administrator who rewrites rows *and* recomputes every hash after them produces
a chain that verifies. Proving otherwise needs a key the database does not hold
or a third-party timestamp — that is NOM-151 work, and it is out of scope here.

## What performance costs, and what it sacrifices

- **One INSERT per event**, no batch queue, no worker to run: the row is durable
  as soon as the call returns.
- **A failed audit write does not break the user's operation** by default
  (`audit_strict = false`): the failure is logged as an `error` with the action
  and the exception message, and `record()` returns `null`. The trade-off is
  explicit — an entry can be missing while the operation it describes succeeded.
  A project that cannot accept that sets `audit_strict = true` and gets the
  exception instead; that is the right setting while developing, because it
  turns a mistyped event into a failure you see immediately.
- **The write is synchronous.** The user's request waits for the INSERT. The
  alternative (buffering events to flush later) needs a queue and a worker, and
  it turns "the entry is there" into "the entry will be there" — not what an
  audit trail is for.
- **No read caching**: the screen queries what is stored, every time.

## CLI

```bash
bin/cli_run.sh audit/tools/verify             # prints the verifier's JSON, exit 1 when broken
bin/cli_run.sh audit/tools/purge 2025-01-01   # needs audit_purge_enabled; prints rows removed
```

Neither asks for a user: shell access is the authority for an unattended run,
and the purge still records itself with `auth_method` `none` and no user id.

## Running the suite

The suite boots the **consumer project's** framework, so it needs a project that
has this module installed:

```bash
MGR_PROJECT_ROOT="$PWD" vendor/bin/phpunit -c vendor/ixaya/manager-module-audit/phpunit.xml
```

```bash
vendor/bin/phpstan analyse -c vendor/ixaya/manager-module-audit/phpstan.neon --memory-limit=2G
```

## Out of scope

Cryptographic signing with a trusted timestamp (NOM-151 is its own product),
streaming to a SIEM, alerting on suspicious activity, and re-verification of a
chain that spans several databases.

## Where this module is written

`audit` is developed in the modules monorepo, in `packages/audit` of
[Ixaya/manager-modules](https://github.com/Ixaya/manager-modules). This
repository is a mirror generated by that repository's split: a commit made here
is lost on the next release. Issues and code live in the monorepo.
