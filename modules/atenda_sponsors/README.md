# ixaya/manager-module-atenda_sponsors

Sponsors per event, their tier and the benefits delivered to each of them.

Atenda v1 skeleton: the data model and one read endpoint. No UI, no writes.

| | |
|---|---|
| module | `atenda_sponsors` |
| package | `ixaya/manager-module-atenda_sponsors`, `type: ixaya-manager-module` |
| framework | `manager: ^2.5` |
| endpoint | `GET /atenda_sponsors/api/sponsors` (`LEVEL_MEMBER`) |
| migration | `migrations/default/20261229120600_Atenda_sponsors.php` |

## Tables

| table | what it holds |
|---|---|
| `atenda_sponsor` | A sponsoring company in one event. |
| `atenda_sponsor_benefit` | What was promised and how much of it is delivered. |

No cross-module ids.

## The endpoint

`GET /atenda_sponsors/api/sponsors` answers the rows of the caller's tenant plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER` and
belongs to an `atenda_account` (otherwise `403`, tenant not found). The tenant is
resolved from the authenticated caller, never from a request parameter:

```json
{"status":1,"module":"atenda_sponsors","resource":"sponsors","total":0,"data":[]}
```

## Relations

Foreign keys are declared **inside** this module only. A column that names a row
of another Atenda module is an indexed integer without a constraint, because the
migration runner visits modules in alphabetical order, not dependency order
(`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
