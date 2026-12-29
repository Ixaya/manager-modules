# ixaya/manager-module-atenda_exhibitors

Exhibiting companies, their booth and the staff that mans it.

Atenda v1 skeleton: the data model and one read endpoint. No UI, no writes.

| | |
|---|---|
| module | `atenda_exhibitors` |
| package | `ixaya/manager-module-atenda_exhibitors`, `type: ixaya-manager-module` |
| framework | `manager: ^2.5` |
| endpoint | `GET /atenda_exhibitors/api/exhibitors` (`LEVEL_MEMBER`) |
| migration | `migrations/default/20261229120700_Atenda_exhibitors.php` |

## Tables

| table | what it holds |
|---|---|
| `atenda_exhibitor` | An exhibiting company in one event. |
| `atenda_exhibitor_booth` | The floor plan position: one booth per exhibitor, code unique per event. |
| `atenda_exhibitor_staff` | Who works the stand. person_id points at atenda_registrations' person. |

Cross-module ids carried as plain indexed integers: `person_id`.

## The endpoint

`GET /atenda_exhibitors/api/exhibitors` answers the rows of the caller's tenant plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER` and
belongs to an `atenda_account` (otherwise `403`, tenant not found). The tenant is
resolved from the authenticated caller, never from a request parameter:

```json
{"status":1,"module":"atenda_exhibitors","resource":"exhibitors","total":0,"data":[]}
```

## Relations

Foreign keys are declared **inside** this module only. A column that names a row
of another Atenda module is an indexed integer without a constraint, because the
migration runner visits modules in alphabetical order, not dependency order
(`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
