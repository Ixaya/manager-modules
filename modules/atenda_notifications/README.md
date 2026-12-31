# ixaya/manager-module-atenda_notifications

Notification campaigns, their per-person deliveries and series subscriptions.

Atenda v1 skeleton: the data model and one read endpoint. No UI, no writes.

| | |
|---|---|
| module | `atenda_notifications` |
| package | `ixaya/manager-module-atenda_notifications`, `type: ixaya-manager-module` |
| requires | `php: ^8.3`, `ixaya/manager: ^2.5` |
| endpoint | `GET /atenda_notifications/api/notifications` (`LEVEL_MEMBER`) |
| migration | `migrations/default/20261229120900_Atenda_notifications.php` |

## Install

This package is `ixaya/manager-module-atenda_notifications`; it requires `php: ^8.3` and
`ixaya/manager: ^2.5` (verified against 2.5.2), plus PostgreSQL for the migrations
(`pdo_pgsql`).

It does **not** resolve from Packagist: there is no registry entry, and that is a
decision, not an omission — the modules are written, gated and released in
[`Ixaya/manager-modules`](https://github.com/Ixaya/manager-modules), one directory
per package. `composer require ixaya/manager-module-atenda_notifications` alone answers
"could not be found". The real alternative is the clone below, read as a `path`
repository.

The blocks that follow are the ones that were run, as written and in this order, in
an empty project built from the framework's own `sample/`: they end with the 13
migrations applied and the twelve endpoints answering. They are reproduced
literally from
[atenda-docs.pages.dev/modules](https://atenda-docs.pages.dev/modules/), whose
`verify-install.sh` downloads that page and runs its blocks without editing a
character. The twelve modules share the run, so following them installs this module
and the other eleven.

0. A Manager project, if you do not have one

```bash
composer require ixaya/manager
cp -r vendor/ixaya/manager/sample/. .
```

Point `.env` and `.env.priv` at a database (the sample ships `.env.sample` and
`.env.sample.priv`). Nothing else of the project is touched by Atenda.

1. Point Composer at the monorepo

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
console, billing and the encrypted gateway credentials are not in these modules and
are not required to install or run them. A deployment without that plane is a
normal Manager project. See
[atenda-docs.pages.dev/packages](https://atenda-docs.pages.dev/packages/) for what
stays closed.

## Tables

| table | what it holds |
|---|---|
| `atenda_notification` | A campaign: what is said, to which audience, and when. |
| `atenda_notification_delivery` | One row per person and channel: what was sent, to whom, and what failed. |
| `atenda_notification_subscription` | Per-person opt-in per series and topic: publishing the next event does not spam. |

Cross-module ids carried as plain indexed integers: `person_id`, `series_id`.

## The endpoint

`GET /atenda_notifications/api/notifications` answers the module's rows plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER`:

```json
{"status":1,"module":"atenda_notifications","resource":"notifications","total":0,"data":[]}
```

## Relations

Foreign keys are declared **inside** this module only. A column that names a row
of another Atenda module is an indexed integer without a constraint, because the
migration runner visits modules in alphabetical order, not dependency order
(`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
