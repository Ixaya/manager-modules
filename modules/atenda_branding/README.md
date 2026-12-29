# ixaya/manager-module-atenda_branding

Per-tenant brand, with an optional per-event override, and its assets.

Atenda v1 skeleton: the data model and one read endpoint. No UI, no writes.

| | |
|---|---|
| module | `atenda_branding` |
| package | `ixaya/manager-module-atenda_branding`, `type: ixaya-manager-module` |
| framework | `manager: ^2.5` |
| endpoint | `GET /atenda_branding/api/brands` (`LEVEL_MEMBER`) |
| migration | `migrations/default/20261229121000_Atenda_branding.php` |

## Tables

| table | what it holds |
|---|---|
| `atenda_brand` | event_id = 0 is the tenant's default brand; a row with event_id > 0 overrides it. |
| `atenda_brand_asset` | Every file a brand resolved: kept so a published page never points at a dead URL. |

No cross-module ids.

## The endpoint

`GET /atenda_branding/api/brands` answers the rows of the caller's tenant plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER` and
belongs to an `atenda_account` (otherwise `403`, tenant not found). The tenant is
resolved from the authenticated caller, never from a request parameter:

```json
{"status":1,"module":"atenda_branding","resource":"brands","total":0,"data":[]}
```

## Relations

Foreign keys are declared **inside** this module only. A column that names a row
of another Atenda module is an indexed integer without a constraint, because the
migration runner visits modules in alphabetical order, not dependency order
(`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
