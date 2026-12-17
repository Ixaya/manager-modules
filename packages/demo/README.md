# ixaya/manager-module-demo

A deliberately boring reference module for [Ixaya Manager](https://github.com/Ixaya/Manager).
It is the smallest thing that still is a whole module — one HTTP route, one
migration with its reverse, one permission, ES/EN strings — so the module
lifecycle can be exercised end to end without a product in the way.

| | |
|---|---|
| package | `ixaya/manager-module-demo`, `type: ixaya-manager-module` |
| module | `demo` — the name its `module.json` declares |
| contract | `1` |
| framework | `manager: ^2.5` |
| tables | `demo_ping`, under the declared `demo_` prefix |
| dependencies | none beyond PHP and the framework |

## What is in here

| Path | What it proves |
|---|---|
| `module.json` | the manifest: every required field of contract v1, plus the `demo_` table prefix |
| `controllers/api/Ping.php` | one route, the permission it requires, and the language it answers in |
| `migrations/default/20261214160000_Demo_ping.php` | `up()` creates `demo_ping`, `down()` drops it |
| `language/english/demo_lang.php`, `language/spanish/demo_lang.php` | the same key and the same text in both locales |
| `composer.json` | the package: `type: ixaya-manager-module`, MIT, no dependencies |

## The route

```
GET /demo/api/ping
```

Requires an authenticated caller of at least `LEVEL_MEMBER` — that is the
module's permission, declared in the controller as
`group_methods['*']['level']` and enforced by the framework before the method
runs. A request without an API key is answered `401` and never reaches the
action.

With a valid key it answers JSON:

```json
{"status":1,"module":"demo","language":"english","message":"The demo module is running.","pings":1}
```

`language` follows `Accept-Language` (`en`, `en-us`, `es`, `es-es`, `es-mx`)
and falls back to the project's configured language. `pings` is the number of
rows in `demo_ping`: the endpoint records its own call, which is the shortest
way to see the migration from HTTP. A module with real data would do that on a
`POST`, not a `GET`.

## Install

The module registry has to be on. In the consuming project:

```php
// application/config/modules.php
$config['modules_registry'] = true;
```

and the framework hook registered, as contract v1 describes
(`MGR_Bootstrap::modules()` on `post_controller_constructor`).

Then:

```bash
composer require ixaya/manager-module-demo

bin/cli_run.sh manager/tools modules list        # demo, origin composer, disabled
bin/cli_run.sh manager/tools modules verify demo # exit 0
bin/cli_run.sh manager/tools modules enable demo
bin/cli_run.sh manager/tools migrate             # runs the module's own migration
```

`modules install ixaya/manager-module-demo` is the same install with the
activation prompt on top; the `composer require` above is the part that decides
where the package lands.

Installing a module does **not** make it serve routes: `enable` is the explicit
decision, and it only edits the project's `application/config/modules.php`.

## Where the package lands

Measured on a clean project with no `composer/installers` and no Composer plugin
of ours: a `type: ixaya-manager-module` package is installed in
`vendor/<vendor>/<package>/` — here `vendor/ixaya/manager-module-demo/` — and
never in `application/modules/`:

```bash
composer require ixaya/manager-module-demo
ls vendor/ixaya/                     # manager  manager-module-demo
composer show ixaya/manager-module-demo | grep -E '^(type|path)'
```

So the manager resolves an installed module through Composer's own metadata —
`Composer\InstalledVersions::getInstalledPackagesByType('ixaya-manager-module')` for
*which*, `getInstallPath()` for *where* — instead of assuming `vendor/`. A path
repository, a mirror, `--prefer-source` and a plugin that relocates packages all
resolve the same way. The module's name comes from its `module.json`, not from
its directory: `manager-module-demo/` is the package, `demo` is the module.

No module is ever written into the framework's tree. `system/package/modules/`
holds the framework's own `manager` module and nothing else.

If the registry reports `demo` as *outside the registry's module locations*, the
framework in use still resolves modules only from `application/modules/` and
`system/package/modules/`: the package is installed and listed, but it will not
route until that resolution is in place. The manifest and the migration are
still valid, and `modules verify` still answers for them.

## Remove

Disabling and removing are two different promises:

- `disable` stops the module routing and migrating. It deletes no file, no
  table and no recorded migration — that is all "disabled" has ever meant.
- `remove` runs `composer remove` and drops the module from the project's
  registry config. It refuses to remove a package whose migrations are recorded
  as applied, because that would leave the tables behind.

So when the module's migration has been applied, the order is: roll back, then
disable, then remove. The rollback has to happen **while the module is still
enabled** — a disabled module is not a migration target at all and the runner
cannot see it.

The module key is not a module location: it is the path Composer installed the
package at, relative to the project, with its `/` written as `:`. `bin/cli_run.sh`
hands the arguments through as they are — it is the framework's
`CI_URI::_parse_argv()` that joins them with `/`, so any `/` inside the key
becomes a segment separator and the key arrives split. The `:` form survives
that join, and `Tools::migrate_database()` turns it back into `/` with
`str_replace(':','/', $module_key)`.

`manager/tools plan` lists every target it can see as `<key>:<connection>`, so
read the key from there rather than guess — and drop the trailing connection
segment, which `migrate` does not take:

```bash
bin/cli_run.sh manager/tools plan     # <key>:<connection>, e.g. vendor:ixaya:manager-module-demo:default
bin/cli_run.sh manager/tools migrate 0 vendor:ixaya:manager-module-demo 1   # key without ":default"; down(), to version 0
bin/cli_run.sh manager/tools modules disable demo
bin/cli_run.sh manager/tools modules remove ixaya/manager-module-demo
```

`vendor:ixaya:manager-module-demo` is the key of an ordinary install: the
`plan` label above minus its last segment, `:default`. A path repository that
lands the package somewhere else prints its own, e.g. `demo-pkg:default` for a
package installed at `demo-pkg/`, whose key is `demo-pkg`. `0` is the version to
roll back to and the trailing `1` is `confirm_downgrade` — without it the
runner refuses to go backwards.

A key that matches no target is one `[WARN] …:default -> not found` and **exit
code 0**: nothing was rolled back and the shell still reports success. A copied
`vendor:ixaya:manager-module-demo:default`, or the `modules:demo` this README
printed before, gets exactly that — `modules/` is a location prefix, and the
package is not in a location.

After that `demo_ping` is gone, the module is out of
`application/config/modules.php`, and Composer has deleted
`vendor/ixaya/manager-module-demo/`.

If `remove` still answers *has applied migrations* with `version 0`, the
framework in use records a completed rollback as a row instead of dropping it.
The module's schema is already down by then, so `--force` is safe there; a
framework whose runner drops the row needs no flag.

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.

## Where this module is written

`demo` is developed in the modules monorepo, in `packages/demo` of
[Ixaya/manager-modules](https://github.com/Ixaya/manager-modules). This
repository is a mirror generated by that repository's split: a commit made here
is lost on the next release. Issues and code live in the monorepo.
