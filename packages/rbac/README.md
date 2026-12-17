# ixaya/manager-module-rbac

Permissions for [Ixaya Manager](https://github.com/Ixaya/Manager), layered on top of
the tables the framework already has. This release is the data model, its
migrations and the resolver: a `MGR_Auth_provider` the core seam asks before it
falls back to the group/level check it has always applied.

> **`0.2.1` is not usable: do not install it.** Composer resolves it silently — its
> `require` is nothing but `php ^8.3` — and then the resolver dies at load time:
> `Warning: require_once(…/MGR_Auth_provider.php): Failed to open stream`, followed by
> `Fatal error: … Failed opening required '…/MGR_Auth_provider.php'`, exit `255`. That
> class comes from an `ixaya/manager` **that no published release ships yet** (see
> [Requirements](#requirements)). The fix is `0.2.2`, published once that framework
> release exists. The `0.2.1` tag is not moved: tags are immutable, and what gets
> corrected here is the default branch of this package.

| | |
|---|---|
| package | `ixaya/manager-module-rbac`, `type: ixaya-manager-module` |
| module | `rbac` — the name its `module.json` declares |
| contract | `1` |
| framework | `ixaya/manager` **with the `MGR_Auth` seam** — no published release ships it yet |
| tables | `permission`, `role_permission`, `user_permission` |
| dependencies | `php ^8.3`, plus that framework: the latest published tag is `2.5.2`, and its dist has no `MGR_Auth_provider.php` |

## What is in here

| Path | What it is |
|---|---|
| `module.json` | the manifest: contract v1 fields, and the three tables the module owns |
| `composer.json` | the package; it requires only `php ^8.3`, which is why Composer installs `0.2.1` on a `2.5.2` project without a word — the framework it actually needs is declared from the next release on ([Requirements](#requirements)) |
| `libraries/Rbac_auth_provider.php` | the resolver: a `MGR_Auth_provider` the core seam registers |
| `migrations/default/20261214230000_Rbac_permission.php` | `permission` — the catalogue of slugs |
| `migrations/default/20261214230001_Rbac_role_permission.php` | `role_permission` — a group grants a permission |
| `migrations/default/20261214230002_Rbac_user_permission.php` | `user_permission` — one user's `allow`/`deny` exception |
| `tests/Rbac_auth_providerTest.php` | the resolver's cases, run against a booted project |
| `LICENSE` | MIT, Copyright (c) 2026 Ixaya |

Each migration carries its own `down()`, and each is separate from the others so a
project can adopt the catalogue before it uses grants, or drop the per-user
exceptions without losing the catalogue.

## Requirements

- PHP `^8.3`.
- An `ixaya/manager` **that carries the `MGR_Auth` seam**: `system/libraries/MGR_Auth.php`
  and `system/libraries/MGR_Auth_provider.php`. **No published release ships it yet** —
  the latest tag is `2.5.2`, and its dist has no `MGR_Auth*` file at all. The seam is on
  `master` of [Ixaya/Manager](https://github.com/Ixaya/Manager), and the release that
  publishes it is the framework's next minor, still in preparation. No version number is
  written here on purpose: naming a release before it exists is the same kind of promise
  this page is correcting.

What a project gets, and does not get, on `2.5.2` — measured, not assumed:

| | |
|---|---|
| **works** | the data model. The three migrations extend `MGR_Migration_builder`, which `2.5.2` ships, and load nothing from the seam: `bin/cli_run.sh manager/tools/migrate` creates `permission`, `role_permission` and `user_permission`, and `manager/tools/migrate 0 modules:rbac 1` drops them again |
| **does not work** | registering the resolver. `libraries/Rbac_auth_provider.php` runs `require_once MGRPATH . 'libraries/MGR_Auth_provider.php'` when the file is loaded, so the `auth_providers` entry of [Registering it](#registering-it) is what fails — exit `255`, before `decide()` is ever reached |

Nothing in this module hides that: the resolver stays as written, because a seam that
degrades into silence is worse than one that fails where it can be seen.

## What this module does not do

It does not touch `user`, `group`, `user_group` or `user_key`: no column is added,
renamed, retyped or migrated. Group `level` keeps meaning what it means today for
API keys and for every deployed application, and `group.name` stays the identity a
grant is written against. A project that installs this module and writes no rows
behaves exactly as it did before.

## The resolver

`libraries/Rbac_auth_provider.php` implements `MGR_Auth_provider::decide()`. The
core seam (`MGR_Auth`) asks it, in this order:

1. a `user_permission` row with `effect = deny` for this user → **false**, and it
   beats every other row;
2. a `user_permission` row with `effect = allow` → **true**;
3. a `role_permission` row whose `role` is one of the user's
   `get_user_group_names()` → **true**;
4. a slug the catalogue does not contain → **abstain** (`null`), so the seam
   answers with the group/level gate the route declares, exactly as it did
   before this module existed.

A slug **in** the catalogue is RBAC-managed: with no grant and no exception it
answers false, and the legacy gate is not consulted. That is what makes adopting
the catalogue a deliberate act — seeding a slug starts enforcing it — so seed the
slugs a route actually checks, not the whole expected inventory.

Fail closed, always with an `error` log entry: a query that cannot run denies, and
an `effect` that is neither `allow` nor `deny` denies.

### Registering it

The provider is opt-in, in the project, and never by the framework's own code:

```php
// application/config/auth.php
$config['auth_providers'] = [
	'Rbac_auth_provider' => APPPATH . 'modules/rbac/libraries/Rbac_auth_provider.php',
];
```

`MGR_Bootstrap::auth()` reads that map on `post_controller_constructor` and
registers each class on the seam; the hook entry lives in
`application/config/hooks.php`. With no entry there, the seam has no providers and
every route keeps deciding on its own group/level configuration.

That entry is also the one step that needs the seam: on a `2.5.2` project, adding
it is what fails (see [Requirements](#requirements)).

### From a route

A REST controller opts in per action, next to the gate it already declares:

```php
protected $group_methods = [
	'index' => ['permission' => 'wiki.page.list', 'group' => 'admin', 'level' => 5],
];
```

`permission` wins over the group/level gate for that action, and the `group`/`level`
of the same entry become the fallback the seam applies when the slug is not in the
catalogue. Actions without a `permission` key are untouched.

## The schema

### `permission`

| Column | Type | Notes |
|---|---|---|
| `id` | unsigned INT, PK, auto | |
| `slug` | VARCHAR(191), NOT NULL, unique | `domain.resource.action`, e.g. `wiki.page.edit` |
| `description` | VARCHAR(255), NULL | |
| `create_date` | TIMESTAMP, NULL | defaults on insert |
| `last_update` | TIMESTAMP, NULL | defaults on insert, updates on every write |

`slug` is the identity the resolver is called with, and the unique index is what
makes a second insert of the same slug fail instead of shadowing the first. The
column compares case- and accent-sensitively: normalise to lowercase before
writing (`strtolower()`), so `wiki.page.edit` and `Wiki.Page.Edit` cannot become
two rows.

### `role_permission`

| Column | Type | Notes |
|---|---|---|
| `id` | unsigned INT, PK, auto | |
| `role` | VARCHAR(100), NOT NULL | a `group.name` |
| `permission_id` | unsigned INT, NOT NULL | FK → `permission.id`, `ON DELETE CASCADE` |

Unique on `(role, permission_id)`. `role` is the group's **name**, not its id: the
resolver compares against `Rest_user_group::get_user_group_names()`, and that call
returns names. It is also the only option that is safe here — `group.name` carries
no unique key, so no foreign key could point at it; renaming a group, or dropping
it, would silently orphan or cascade grants. Write grants against the name, and
treat a rename as a data change the operator makes deliberately.

### `user_permission`

| Column | Type | Notes |
|---|---|---|
| `id` | unsigned INT, PK, auto | |
| `user_id` | unsigned INT, NOT NULL | FK → `user.id`, `ON DELETE CASCADE` |
| `permission_id` | unsigned INT, NOT NULL | FK → `permission.id`, `ON DELETE CASCADE` |
| `effect` | VARCHAR(5), NOT NULL | `allow` or `deny` |

Unique on `(user_id, permission_id)`, so one user holds at most one exception per
permission and can never be both allowed and denied. `effect` is a `VARCHAR` and
not `MgrFieldType::Enum` on purpose: the builder only enforces an `Enum` on
MySQL, and a column that refuses `deny` on one engine and accepts anything on
another is worse than one that validates in the resolver.

Both foreign keys cascade: deleting a user or a permission removes the grants that
named it, and no row can point at a user or permission that no longer exists.

### Indexes

`permission.slug` is unique. On the two grant tables the composite unique key is
`(role, permission_id)` and `(user_id, permission_id)`: its leading column is the
one the resolver filters on, so a lookup by `role`, by `user_id`, or by the
`IN (…)` form a user's several groups produce is an index lookup and not a scan
(`EXPLAIN` on all three forms is in the card's evidence). `permission_id` gets the
index the engine creates for the foreign key on MySQL/MariaDB; on PostgreSQL the
foreign key does not index and none is needed — the resolver reads
role → permission, never the reverse.

## Running the migrations

```bash
bin/cli_run.sh manager/tools/migrate                    # forward, all targets
bin/cli_run.sh manager/tools/migrate 0 modules:rbac 1   # reverse: the three down()s
```

The module records its version under the key `modules/rbac` in `migration_time_path`,
one row per module location. Reversing leaves that row at version `0` (the
framework's runner keeps the row); migrating forward again recreates the tables.

## Decisions

- A permission is identified by its `slug` and not by an id a module invents: the
  slug is what a controller passes to `can()`, and it survives a re-install.
- Grants are stored against `group.name` and `user.id`, which are the two things
  the framework already resolves; nothing is denormalised from `group`.
- `tables` in the manifest lists the three table names rather than a shared
  prefix, because the contract's R4 gate checks that every table a module creates
  starts with a declared prefix, and these three names are what the framework's
  RBAC contract fixes.
- The resolver abstains for a slug outside the catalogue instead of denying: an
  abstention is what lets the core fall back to `validate_group()`/level and keeps
  a project that writes no rows answering as it did before.
- `role_permission.role` is compared against `get_user_group_names()`, so a
  per-request cache of the user's groups is reused rather than a second query
  written here.
- The provider denies when the rbac tables are absent or a query fails, and logs
  it: an authorization layer that cannot answer must not grant.

## Where this module is written

`rbac` is developed in the modules monorepo, in `packages/rbac` of
[Ixaya/manager-modules](https://github.com/Ixaya/manager-modules). This
repository is a mirror generated by that repository's split: a commit made here
is lost on the next release. Issues and code live in the monorepo.
