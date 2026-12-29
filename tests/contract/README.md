# Contract suite — Atenda v1 module API

Every operation documented in [`docs/api/atenda-v1/openapi.yaml`](../../docs/api/atenda-v1/openapi.yaml)
is called against a live instance, and the body is validated **against the schema the
document declares** — with `ajv` (JSON Schema 2020-12, which is what OpenAPI 3.1 uses).
There are no hand-written field lists here: the document is the expectation, so a
document and a response cannot drift apart silently.

What the suite enforces, per run:

| case | what it proves |
|---|---|
| one per documented operation | `200`, body validates, `module` and `resource` are the documented constants, the row count respects `limit`, `total ≥ rows` |
| no credential | no response carries a key named `password`/`secret`/`credential*`/`token`/`api_key`, nor the canary the fixture writes into `atenda_gateway.credentials_ciphertext` |
| `pagination` | `page=1&limit=1` and `page=2&limit=1` return different rows, a page past the end is empty with the same `total`, `limit=1000` is clamped to 100, garbage input falls back to page 1 / limit 50 |
| `no-key`, `wrong-key` | `401` and the body matches the documented `Error` schema |
| `no-tenant` | `403` with `code: tenant_not_found` (only when a key of a tenant-less caller is provided) |
| `qr-spec` | the test vector of [`qr-boleto.md`](../../docs/api/atenda-v1/qr-boleto.md) is recomputed from the algorithm that same page describes, the payload stays in the 27–60 byte window, and the page states that the mobile app and the web panel share one format |

## Run it

```bash
# 1. a consumer project with the atenda_* modules linked in application/modules,
#    migrated against a reachable database (anything that runs Manager).
#    tools/ci-consumer-project.sh builds one; CI does it per job.
cd tests/contract && npm ci                 # ajv + yaml, dev only
APP=/path/to/consumer \
PGPORT=5432 PGUSER=manager DBNAME=manager_test PHP=php \
  bash run.sh
```

`run.sh` applies [`fixture.sql`](fixture.sql) (one tenant, two events, two people, a
paid and a courtesy ticket type, and a canary in the encrypted credential column),
mints two API keys through the scaffolding controller in
[`app/`](app/application/modules/contract_fixture/controllers/Seed.php), serves the
project and runs `run.mjs`. Keys are printed by the controller and captured into
`.keys` (git-ignored); they are never echoed in the log.

Running the suite by hand against an instance you already have:

```bash
ATENDA_API_KEY=<member key> ATENDA_API_KEY_NO_TENANT=<tenant-less key> \
ATENDA_BASE_URL=http://127.0.0.1:8097 node run.mjs
```

## Lint the document

```bash
npx --yes @redocly/cli@2.99.0 lint docs/api/atenda-v1/openapi.yaml
```
