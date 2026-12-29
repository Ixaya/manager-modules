# ixaya/manager-module-atenda_notifications

Notification campaigns, their per-person deliveries and series subscriptions.

Atenda v1 skeleton: the data model and one read endpoint. No UI, no writes.

| | |
|---|---|
| module | `atenda_notifications` |
| package | `ixaya/manager-module-atenda_notifications`, `type: ixaya-manager-module` |
| framework | `manager: ^2.5` |
| endpoint | `GET /atenda_notifications/api/notifications` (`LEVEL_MEMBER`) |
| migration | `migrations/default/20261229120900_Atenda_notifications.php` |

## Tables

| table | what it holds |
|---|---|
| `atenda_notification` | A campaign: what is said, to which audience, and when. |
| `atenda_notification_delivery` | One row per person and channel: what was sent, to whom, and what failed. |
| `atenda_notification_subscription` | Per-person opt-in per series and topic: publishing the next event does not spam. |

Cross-module ids carried as plain indexed integers: `person_id`, `series_id`.

## The endpoint

`GET /atenda_notifications/api/notifications` answers the rows of the caller's tenant plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER` and
belongs to an `atenda_account` (otherwise `403`, tenant not found). The tenant is
resolved from the authenticated caller, never from a request parameter:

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
