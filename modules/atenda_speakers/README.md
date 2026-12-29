# ixaya/manager-module-atenda_speakers

Speaker profiles per account and their role in each event; the person is not duplicated.

Atenda v1 skeleton: the data model and one read endpoint. No UI, no writes.

| | |
|---|---|
| module | `atenda_speakers` |
| package | `ixaya/manager-module-atenda_speakers`, `type: ixaya-manager-module` |
| framework | `manager: ^2.5` |
| endpoint | `GET /atenda_speakers/api/speakers` (`LEVEL_MEMBER`) |
| migration | `migrations/default/20261229120100_Atenda_speakers.php` |

## Tables

| table | what it holds |
|---|---|
| `atenda_speaker` | Reusable profile per tenant. person_id points at atenda_registrations' person. |
| `atenda_speaker_event` | Which speaker appears at which event, and in what role. |

Cross-module ids carried as plain indexed integers: `person_id`.

## The endpoint

`GET /atenda_speakers/api/speakers` answers the rows of the caller's tenant plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER` and
belongs to an `atenda_account` (otherwise `403`, tenant not found). The tenant is
resolved from the authenticated caller, never from a request parameter:

```json
{"status":1,"module":"atenda_speakers","resource":"speakers","total":0,"data":[]}
```

## Relations

Foreign keys are declared **inside** this module only. A column that names a row
of another Atenda module is an indexed integer without a constraint, because the
migration runner visits modules in alphabetical order, not dependency order
(`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
