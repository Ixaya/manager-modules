# ixaya/manager-module-atenda_tickets

Ticket types per event and the issued ticket — the QR code and its scan log.

Atenda v1 skeleton: the data model and one read endpoint. No UI, no writes.

| | |
|---|---|
| module | `atenda_tickets` |
| package | `ixaya/manager-module-atenda_tickets`, `type: ixaya-manager-module` |
| framework | `manager: ^2.5` |
| endpoint | `GET /atenda_tickets/api/ticket_types` (`LEVEL_MEMBER`) |
| migration | `migrations/default/20261229120400_Atenda_tickets.php` |

## Tables

| table | what it holds |
|---|---|
| `atenda_ticket_type` | What can be bought or granted: price, capacity, sales window. |
| `atenda_ticket` | One issued ticket. code is the QR payload; registration_id points at atenda_registrations. |
| `atenda_ticket_scan` | Every scan attempt, including the rejected ones: the door needs the trail. |

Cross-module ids carried as plain indexed integers: `registration_id`.

## The endpoint

`GET /atenda_tickets/api/ticket_types` answers the rows of the caller's tenant plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER` and
belongs to an `atenda_account` (otherwise `403`, tenant not found). The tenant is
resolved from the authenticated caller, never from a request parameter:

```json
{"status":1,"module":"atenda_tickets","resource":"ticket types","total":0,"data":[]}
```

## Relations

Foreign keys are declared **inside** this module only. A column that names a row
of another Atenda module is an indexed integer without a constraint, because the
migration runner visits modules in alphabetical order, not dependency order
(`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
