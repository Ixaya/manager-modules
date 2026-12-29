# ixaya/manager-module-atenda_agenda

Rooms, tracks, sessions, who speaks in them and which registration reserved a seat.

Atenda v1 skeleton: the data model and one read endpoint. No UI, no writes.

| | |
|---|---|
| module | `atenda_agenda` |
| package | `ixaya/manager-module-atenda_agenda`, `type: ixaya-manager-module` |
| framework | `manager: ^2.5` |
| endpoint | `GET /atenda_agenda/api/sessions` (`LEVEL_MEMBER`) |
| migration | `migrations/default/20261229120200_Atenda_agenda.php` |

## Tables

| table | what it holds |
|---|---|
| `atenda_room` | A physical room of one event. |
| `atenda_track` | A thematic track of one event. |
| `atenda_session` | The agenda slot: when, where, with how many seats. |
| `atenda_session_speaker` | Session line-up. speaker_id points at atenda_speakers. |
| `atenda_session_attendance` | Seat reserved by a registration. registration_id points at atenda_registrations. |

Cross-module ids carried as plain indexed integers: `registration_id`, `speaker_id`.

## The endpoint

`GET /atenda_agenda/api/sessions` answers the rows of the caller's tenant plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER` and
belongs to an `atenda_account` (otherwise `403`, tenant not found). The tenant is
resolved from the authenticated caller, never from a request parameter:

```json
{"status":1,"module":"atenda_agenda","resource":"sessions","total":0,"data":[]}
```

## Relations

Foreign keys are declared **inside** this module only. A column that names a row
of another Atenda module is an indexed integer without a constraint, because the
migration runner visits modules in alphabetical order, not dependency order
(`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
