# ixaya/manager-module-atenda_registrations

The person directory per tenant and the registration of that person to one event.

Atenda v1 skeleton: the data model and one read endpoint. No UI, no writes.

| | |
|---|---|
| module | `atenda_registrations` |
| package | `ixaya/manager-module-atenda_registrations`, `type: ixaya-manager-module` |
| framework | `manager: ^2.5` |
| endpoint | `GET /atenda_registrations/api/people` (`LEVEL_MEMBER`) |
| migration | `migrations/default/20261229120300_Atenda_registrations.php` |

## Tables

| table | what it holds |
|---|---|
| `atenda_person` | Who someone is, per tenant. Survives every event: the multi-event promise. |
| `atenda_registration` | A person's participation in ONE event. ticket_type_id points at atenda_tickets. |

Cross-module ids carried as plain indexed integers: `ticket_type_id`, `user_id`.
The tenant and the event are enforced by foreign keys, not by the model alone.

## The endpoint

`GET /atenda_registrations/api/people` answers the rows of the caller's tenant plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER` and
belongs to an `atenda_account` (otherwise `403`, tenant not found). The tenant is
resolved from the authenticated caller, never from a request parameter:

```json
{"status":1,"module":"atenda_registrations","resource":"people","total":0,"data":[]}
```

## Relations

Foreign keys point at this module's two tables, plus `atenda_account` and
`atenda_event`: the runner visits `atenda_events` first, so both parents exist when
this migration runs. Any other column naming a row of another Atenda module
(`ticket_type_id`, `user_id`) is an indexed integer without a constraint
(`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3 as revised).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
