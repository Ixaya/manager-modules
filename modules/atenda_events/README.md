# ixaya/manager-module-atenda_events

Tenant, event series and events: the spine every other Atenda module hangs from.

Atenda v1 skeleton: the data model and one read endpoint. No UI, no writes.

| | |
|---|---|
| module | `atenda_events` |
| package | `ixaya/manager-module-atenda_events`, `type: ixaya-manager-module` |
| framework | `manager: ^2.5` |
| endpoint | `GET /atenda_events/api/events` (`LEVEL_MEMBER`) |
| migration | `migrations/default/20261229120000_Atenda_events.php` |

## Tables

| table | what it holds |
|---|---|
| `atenda_account` | The tenant: one company, one account, many events. |
| `atenda_event_series` | A yearly congress belongs to a series; the people survive it. |
| `atenda_event` | One occurrence: dates, venue, capacity, publication state. |

No cross-module ids.

## The endpoint

`GET /atenda_events/api/events` answers the module's rows plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER`:

```json
{"status":1,"module":"atenda_events","resource":"events","total":0,"data":[]}
```

## Relations

Foreign keys are declared **inside** this module only. A column that names a row
of another Atenda module is an indexed integer without a constraint, because the
migration runner visits modules in alphabetical order, not dependency order
(`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
