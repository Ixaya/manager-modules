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
| `atenda_account_user` | Which framework user belongs to the tenant: the row the read endpoints resolve the caller's tenant from. One user, one tenant in v1. |
| `atenda_event_series` | A yearly congress belongs to a series; the people survive it. |
| `atenda_event` | One occurrence: dates, venue, capacity, publication state. |

`atenda_account_user.user_id` is a framework user id: an indexed integer, no constraint.

## The endpoint

`GET /atenda_events/api/events` answers the rows of the caller's tenant plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER` and
belongs to an `atenda_account` (otherwise `403`, tenant not found). The tenant is
resolved from the authenticated caller, never from a request parameter:

```json
{"status":1,"module":"atenda_events","resource":"events","total":0,"data":[]}
```

## Relations

Foreign keys are declared **inside** this module, which is the parent of the only
two cross-module keys in v1 (`atenda_person.account_id` and
`atenda_registration.event_id`, both declared by `atenda_registrations`). Any other
column naming a row of another Atenda module is an indexed integer without a
constraint (`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3 as revised).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
