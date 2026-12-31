# Ixaya/manager-modules

The first-party [Ixaya Manager](https://github.com/Ixaya/Manager) modules, in one
repository. This is the source of truth: the modules are written here, gated here
and released from here.

## Why one repository

A module is a Composer package of its own: it declares a `name`
(`ixaya/manager-module-<name>`) and `type: ixaya-manager-module`, and that is all
the framework needs to discover it — no registry, no catalogue file. What a module
does **not** need is a repository of its own. Every first-party module lives in
`modules/<name>/` here, and this is the only copy: there are no satellite
repositories, nothing to split and nothing to keep in sync.

A project consumes them from this tree with a `path` repository, which resolves
each `modules/<name>/composer.json` exactly as a registry would:

```json
{
  "repositories": [
    { "type": "path", "url": "../manager-modules/modules/*" }
  ]
}
```

What it buys:

- **Atomic changes across modules.** Changing the identity contract touches `oidc`
  and `saml` in the same commit, reviewed once.
- **One CI.** One workflow, one convention of tags, one place to look.
- **One place to search.** `git log -- modules/wiki` is the history of the wiki.

What it costs: there is no per-module entry on Packagist, so `composer require
ixaya/manager-module-wiki` does not resolve from the internet. A project points at
this monorepo, or a module ships inside a project's `application/` as the module
contract already allows. Publishing to a registry is a decision nobody has taken;
if it is taken, it will not be by resurrecting one repository per module.

## Installing the Atenda modules

The twelve `atenda_*` modules together are a working Atenda v1: install them from
this clone, in this order. Requirements: PHP `^8.3`, `ixaya/manager: ^2.5`
(verified against 2.5.2) and PostgreSQL with `pdo_pgsql` for the migrations.

The blocks are the ones that were run, as written and in this order, in an empty
project built from the framework's own `sample/`: they end with the 13 migrations
applied and the twelve endpoints answering. They are reproduced literally from
[atenda-docs.pages.dev/modules](https://atenda-docs.pages.dev/modules/), whose
`verify-install.sh` downloads that page and runs its blocks without editing a
character.

0. A Manager project, if you do not have one

```bash
composer require ixaya/manager
cp -r vendor/ixaya/manager/sample/. .
```

Point `.env` and `.env.priv` at a database (the sample ships `.env.sample` and
`.env.sample.priv`). Nothing else of the project is touched by Atenda.

1. Point Composer at this monorepo

```bash
git clone https://github.com/Ixaya/manager-modules.git
composer config repositories.ixaya-modules path "manager-modules/modules/*"
```

The clone without a destination creates `./manager-modules` inside the project, so
the path Composer reads is relative to the project's `composer.json`. The `/*` is
required: a path repository without it points at a single package, not at a
directory of them.

2. Require the modules

```bash
composer require \
  ixaya/manager-module-atenda_events:@dev \
  ixaya/manager-module-atenda_agenda:@dev \
  ixaya/manager-module-atenda_speakers:@dev \
  ixaya/manager-module-atenda_registrations:@dev \
  ixaya/manager-module-atenda_tickets:@dev \
  ixaya/manager-module-atenda_memberships:@dev \
  ixaya/manager-module-atenda_sponsors:@dev \
  ixaya/manager-module-atenda_exhibitors:@dev \
  ixaya/manager-module-atenda_b2b:@dev \
  ixaya/manager-module-atenda_notifications:@dev \
  ixaya/manager-module-atenda_branding:@dev \
  ixaya/manager-module-atenda_payments:@dev
```

`@dev` is not decoration: no version of these packages is tagged yet, so Composer
resolves them as `dev-main` and refuses the requirement without it.

3. Put each module where the HMVC loader looks for it

```bash
for pkg in vendor/ixaya/manager-module-atenda_*; do
  ln -s "../../$pkg" "application/modules/$(basename "$pkg" | sed 's/^manager-module-//')"
done
```

Manager 2.5.2 does not resolve a module from the Composer install path; its loader
reads `application/modules/`. The symlink keeps Composer as the owner of the version
and the loader finding the module where it looks.

4. Migrate

```bash
php public/index.php manager/tools migrate
```

That prints one `[ ok ]` per migration — thirteen of them, twelve modules and the
framework's own.

No SaaS control plane is needed: provisioning of tenants, plan limits, the customer
console, billing and the encrypted gateway credentials are not in these packages and
are not required to install or run them. A deployment without that plane is a normal
Manager project — see [atenda-docs.pages.dev/packages](https://atenda-docs.pages.dev/packages/)
for what stays closed.

## Layout

```
modules/<name>/        one Composer package, one Manager module
  module.json           the manifest: contract v1
  composer.json         the package: type ixaya-manager-module
  README.md             what it is, for the consumer
  src?                  the module's own directories (libraries/, models/, …)
  tests/                the suite, run inside a consumer project
  phpstan.neon          the static-analysis config, when the module ships one
tools/
  validate-modules.php  the contract v1 gate
  self-test.php         proves the gate fails on a broken manifest
  ci-consumer-project.sh  builds the project the gates run inside
  new-module.sh         scaffolds modules/<name>/ with its manifest and composer.json
```

The directory name **is** the module name: `modules/wiki/module.json` declares
`"name": "wiki"`, and the gate refuses anything else.

One package holds one module, and the package root **is** the module root
(D-MODULES-2): `modules/<name>/module.json` sits beside `controllers/` because
that directory *is* the module. That is the convention of this monorepo, not a
rule of contract v1 — the contract asks for the manifest at the root of whichever
directory is the module, and a package that wrapped its module in a `<name>/`
subdirectory was compliant with it. Such a container cannot be published flat
here, which is why the four packages that shipped that way were flattened before
they came in (see [History](#history)).

## Adding a module

1. `mkdir modules/<name>`, write `module.json`, `composer.json`, `README.md` and
   the module's directories. The manifest fields and their rules are the
   [module contract v1](https://manager.ixaya.org/modules/contract); the shortest
   honest reference is `modules/demo`.
2. `php tools/validate-modules.php` — it must print `0 error(s)`.
3. Commit to `main`. The gate runs on every push and on every pull request.

Writing a module is a directory and a commit. No repository is created, no deploy
key is issued and no secret is kept: the module lives, is reviewed and ships from
this tree. A project picks it up with the `path` repository shown above, or copies
the directory into its own `application/`, which the module contract already
contemplates.

If a module ever has to be published to a registry, that is a decision taken then,
with its own cost. It does not change how a module is written, and it is not a
reason to bring back a repository per module.

## Release

A release is a tag here, and the tag is the release note.

```bash
# 1. the version in the manifest, e.g. modules/wiki/module.json: "0.4.0" → "0.4.1"
# 2. the changelog entry, for the person consuming the package
git commit -am "Release 0.4.1: …"
git tag -a wiki-v0.4.1 -m "manager-module-wiki 0.4.1"
git push origin main refs/tags/wiki-v0.4.1
```

What happens then, with no other step:

| Step | What it does |
|---|---|
| `ci` → `contract v1 gate` | refuses the tag if `module.json` does not say `0.4.1` |

Tags are `<module>-v<MAJOR.MINOR.PATCH>`. A plain `0.4.1` tag is not a release: it
names a version without naming the module, and nine modules share one tag
namespace here.

A published version tag is **never** moved. If `wiki-v0.4.1` already exists, the
release is a new version, not a rewrite: bump it.

## The gates

`php tools/validate-modules.php` enforces contract v1 on every manifest: the
required fields, the regex rules, unknown fields as errors, `requires` against the
versions in this monorepo, `provides` against `contracts/`, the declared table
prefixes against what the migrations create (R4), and the package side of the
contract in `composer.json`. Output is `module: field: reason`, one line per
problem, the same shape as `manager/tools modules verify`, and the exit code is 1
when anything fails.

`php tools/self-test.php` is the reason to trust it: twenty-three cases run
against a scratch copy — an untouched tree and a brand-new module without
migrations that must pass, twenty broken manifests asserting that the gate fails
naming the module and the field, and one that fails by name if a real package
ever takes the fixture's name (`self_test_probe`), because a fixture that
silently shadows a package stops proving anything.

`phpstan` runs over every module that ships a `phpstan.neon`, inside a consumer
project built by `tools/ci-consumer-project.sh`.

`phpunit` runs every module's suite in that same consumer project, against a
PostgreSQL service: the framework's migrations and the module's own are applied
first, then `MGR_PROJECT_ROOT=$PWD vendor/bin/phpunit -c
vendor/ixaya/manager-module-<name>/phpunit.xml` decides the job. A module that
ships no `phpunit.xml` is reported as a notice — not as a pass and not as a
failure.

## History

`modules/demo` and `modules/wiki` were moved here from their own repositories
with `git subtree add`, so their history came along: `git log -- modules/wiki`
goes back to the first commit of the wiki. Their repositories stay public and keep
their published tags; from now on they are generated mirrors.

`modules/rbac` (from `release/0.2.0`) and `modules/passkeys` (from `main`) came
the same way on 17-dic-2026, and their splits reproduce exactly the commit each
repository already had — `7cf6ee83ae2b` and `28a283c7553f` — so the first
mirroring was a fast-forward, not a rewrite. The documentation commit that follows
the import is what moves the mirror forward.

The four remaining modules came in the same way on 17-dic-2026, each from the tip
of its package repository and each after its owner made it publishable:

| module | imported from | why it was not here before |
|---|---|---|
| `saml` | `75f8452` (`release/0.1.0`) | its `description` was 211 characters; contract v1 allows 160, so the owner shortened it to 143 (released as 0.1.1) |
| `sessions` | `226fb92` (`release/0.1.0`) | shipped as a container; flattened to the package root (0.2.0) |
| `settings` | `062d4b9` (`release/0.1.0`) | shipped as a container; flattened to the package root (0.2.0) |
| `audit` | `846029c` (`release/0.1.1`) | shipped as a container; flattened to the package root (0.2.0). The tip was `release/0.1.1`, not the default branch |

Each split reproduced the commit its repository already had, so the first
mirroring of each was a fast-forward; the documentation commit that follows every
import is what moves the mirror forward, and it is what each release tag here
points at. Eight modules live here now: `modules/demo`, `wiki`, `rbac`,
`passkeys`, `saml`, `sessions`, `settings` and `audit`. Their package
repositories stay public, keep every tag they published, and are generated
mirrors from now on.

`oidc` is the ninth and it is **not** imported yet, for one measured reason: its
suite drives `MGR_Auth`, the framework's authorization seam, and no
`ixaya/manager` release ships that class — `2.5.2` has no
`system/libraries/MGR_Auth.php`, and neither has any other tag or branch of the
framework repository. The seam exists only as an approved patch on the board.
Importing `oidc` before the seam ships would turn this repository's CI red on a
dependency that is not the module's to fix, so it lands when the seam does —
`0.2.0` is already flattened and waiting in its own repository.

