# ixaya/manager-module-atenda_memberships

Membership levels per tenant and the membership a person holds.

Atenda v1 skeleton: the data model and one read endpoint. No UI, no writes.

| | |
|---|---|
| module | `atenda_memberships` |
| package | `ixaya/manager-module-atenda_memberships`, `type: ixaya-manager-module` |
| framework | `manager: ^2.5` |
| endpoint | `GET /atenda_memberships/api/levels` (`LEVEL_MEMBER`) |
| migration | `migrations/default/20261229120500_Atenda_memberships.php` |

## Tables

| table | what it holds |
|---|---|
| `atenda_membership_level` | What a level grants: rank and the benefits document. |
| `atenda_membership` | A person's current standing. person_id points at atenda_registrations' person. |

Cross-module ids carried as plain indexed integers: `person_id`.

## The endpoint

`GET /atenda_memberships/api/levels` answers the rows of the caller's tenant plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER` and
belongs to an `atenda_account` (otherwise `403`, tenant not found). The tenant is
resolved from the authenticated caller, never from a request parameter:

```json
{"status":1,"module":"atenda_memberships","resource":"membership levels","total":0,"data":[]}
```

## Relations

Foreign keys are declared **inside** this module only. A column that names a row
of another Atenda module is an indexed integer without a constraint, because the
migration runner visits modules in alphabetical order, not dependency order
(`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
