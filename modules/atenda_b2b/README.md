# ixaya/manager-module-atenda_b2b

Opt-in attendee matching and the one-to-one conversations it enables.

Atenda v1 skeleton: the data model and one read endpoint. No UI, no writes.

| | |
|---|---|
| module | `atenda_b2b` |
| package | `ixaya/manager-module-atenda_b2b`, `type: ixaya-manager-module` |
| framework | `manager: ^2.5` |
| endpoint | `GET /atenda_b2b/api/conversations` (`LEVEL_MEMBER`) |
| migration | `migrations/default/20261229120800_Atenda_b2b.php` |

## Tables

| table | what it holds |
|---|---|
| `atenda_b2b_optin` | Nobody is matchable without this row: privacy is the default, not the setting. |
| `atenda_conversation` | One thread per pair per event; person_low_id < person_high_id by construction. |
| `atenda_message` | The messages of a thread, append-only. |

Cross-module ids carried as plain indexed integers: `person_high_id`, `person_id`, `person_low_id`, `sender_person_id`.

## The endpoint

`GET /atenda_b2b/api/conversations` answers the rows of the caller's tenant plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER` and
belongs to an `atenda_account` (otherwise `403`, tenant not found). The tenant is
resolved from the authenticated caller, never from a request parameter:

```json
{"status":1,"module":"atenda_b2b","resource":"conversations","total":0,"data":[]}
```

## Relations

Foreign keys are declared **inside** this module only. A column that names a row
of another Atenda module is an indexed integer without a constraint, because the
migration runner visits modules in alphabetical order, not dependency order
(`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
