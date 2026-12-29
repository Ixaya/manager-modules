# ixaya/manager-module-atenda_payments

Per-tenant gateways with encrypted credentials, the orders and the gateway payments.

Atenda v1 skeleton: the data model and one read endpoint. No UI, no writes.

| | |
|---|---|
| module | `atenda_payments` |
| package | `ixaya/manager-module-atenda_payments`, `type: ixaya-manager-module` |
| framework | `manager: ^2.5` |
| endpoint | `GET /atenda_payments/api/gateways` (`LEVEL_MEMBER`) |
| migration | `migrations/default/20261229121100_Atenda_payments.php` |

## Tables

| table | what it holds |
|---|---|
| `atenda_gateway` | The client's gateway: the ciphertext column never leaves the server, never the API. |
| `atenda_order` | What a registration owes. registration_id points at atenda_registrations. |
| `atenda_payment` | The gateway's own record of a payment attempt, raw payload included. |

Cross-module ids carried as plain indexed integers: `external_id`, `provider_payment_id`, `registration_id`.

## The endpoint

`GET /atenda_payments/api/gateways` answers the rows of the caller's tenant plus the
row count, with a valid `X-API-KEY` whose user is at least `LEVEL_MEMBER` and
belongs to an `atenda_account` (otherwise `403`, tenant not found). The tenant is
resolved from the authenticated caller, never from a request parameter:

```json
{"status":1,"module":"atenda_payments","resource":"gateways","total":0,"data":[]}
```

## Relations

Foreign keys are declared **inside** this module only. A column that names a row
of another Atenda module is an indexed integer without a constraint, because the
migration runner visits modules in alphabetical order, not dependency order
(`ARCHITECTURE-ATENDA-V1.md`, D-ATENDA-3).

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
