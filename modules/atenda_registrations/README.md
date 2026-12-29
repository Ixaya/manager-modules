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

## The endpoint

`GET /atenda_registrations/api/people` answers the module's rows plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER`:

```json
{"status":1,"module":"atenda_registrations","resource":"people","total":0,"data":[]}
```

## Relations

Foreign keys are declared **inside** this module only. A column that names a row
of another Atenda module is an indexed integer without a constraint, because the
migration runner visits modules in alphabetical order, not dependency order
(`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
