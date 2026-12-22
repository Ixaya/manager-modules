# ixaya/manager-module-timestamp

RFC 3161 timestamp seals for [Ixaya Manager](https://github.com/Ixaya/Manager):
a digest goes to a TSA, the token that comes back is stored **byte for byte**,
and every read says whether the token still carries the digest it was stored
with.

This module is an adapter. The DER work — building the `TimeStampReq`, reading
the `TimeStampResp`, extracting the `TSTInfo` — belongs to the shared
`ixaya/rfc3161` client, extracted from `Ixaya/openclockin` (`src/Timestamp/`).
Nothing here re-encodes CMS: a second DER implementation would be a second
truth the day one of them reads a `PkiStatus` or a `DigestAlgorithm`
differently, and NOM-151 A.4.1 requires keeping the token exactly as issued.

| | |
|---|---|
| package | `ixaya/manager-module-timestamp`, `type: ixaya-manager-module` |
| module | `timestamp` — the name its `module.json` declares |
| contract | `1` |
| framework | `manager: ^2.5` |
| tables | `timestamp_seal` |
| dependencies | `ixaya/rfc3161` (`^0.1`), `ext-curl`, `ext-hash`, `php ^8.3` |

## What is in here

| Path | What it is |
|---|---|
| `module.json` | the manifest: contract v1 fields and the one table the module owns |
| `config/timestamp.php` | the shipped defaults — TSA URL, credentials, policy, digest, timeout, permissions |
| `migrations/default/20261222160000_Timestamp_seal.php` | `timestamp_seal`, its indexes, and a `down()` that drops them |
| `models/Timestamp_seal.php` | reads, plus a write surface that refuses to change or delete a row |
| `libraries/Timestamp_tsa_client.php` | the one place a seal request leaves the server (curl, or a transport a project provides) |
| `libraries/Timestamp_verifier.php` | compares a token's imprint with the digest the row holds |
| `libraries/Timestamp_token_reader.php` | hands a stored token back to `ixaya/rfc3161` without touching its bytes |
| `libraries/Timestamp_lib.php` | stamp, verify, list, and the permission check every entry point goes through |
| `libraries/Timestamp_access.php` | who may `timestamp.stamp` and who may `timestamp.verify` |
| `libraries/Timestamp_config.php` | the settings, and the check that names every reason they cannot stamp |
| `controllers/Tools.php` | CLI: `stamp <file>` and `verify <id>` |
| `controllers/api/Seals.php` | REST: `GET index`, `GET view`, `POST stamp` — and nothing that writes a stored seal |
| `controllers/Seals_panel.php` + `views/seals.php` | the one screen: list of seals with the verdict of each |
| `language/{english,spanish}/timestamp_lang.php` | the module's own strings and verdict lines |
| `tests/` | the suite, the stored TSA reply it runs against, and a throwaway TSA for live proofs |
| `LICENSE` | MIT, Copyright (c) 2026 Ixaya |

## Installing it

```bash
composer require ixaya/manager-module-timestamp
```

The framework looks for modules under `application/modules/`, so either link the
package there or add its directory to `modules_locations`:

```bash
ln -s vendor/ixaya/manager-module-timestamp application/modules/timestamp
```

Then give the module its TSA settings, grant the two abilities (see
[Permissions](#permissions)), and create the table:

```bash
bin/cli_run.sh manager/tools/migrate
```

Nothing is granted and nothing is configured out of the box: an installation
that installs this module and stops here can neither stamp nor read seals.

## Configuration

Everything is a config item in `application/config/timestamp.php` (project) or
`config/timestamp.php` (module defaults), and each TSA setting also reads an
environment variable:

| item | env | default | what it means |
|---|---|---|---|
| `timestamp_tsa_url` | `TIMESTAMP_TSA_URL` | *(empty)* | the TSA endpoint. Must be `https`, or loopback for a local TSA |
| `timestamp_tsa_username` | `TIMESTAMP_TSA_USERNAME` | *(empty)* | basic auth, when the TSA asks for it |
| `timestamp_tsa_password` | `TIMESTAMP_TSA_PASSWORD` | *(empty)* | with the line above; never logged |
| `timestamp_policy` | `TIMESTAMP_POLICY` | *(empty)* | the policy OID requested; empty lets the TSA choose |
| `timestamp_digest_algorithm` | `TIMESTAMP_DIGEST_ALGORITHM` | `sha256` | `sha256`, `sha384` or `sha512` |
| `timestamp_timeout` | `TIMESTAMP_TIMEOUT` | `10` | seconds, 1–120 |
| `timestamp_transport` | — | `null` | optional callable replacing the HTTP POST (a TSA behind mTLS, a proxy, the suite) |

The settings are validated **before** anything leaves the server:
`Timestamp_config::problems()` returns every reason the configuration cannot
stamp — empty URL, a URL that is not one, plain `http` to a foreign host, a
policy that is not an OID, an algorithm the client does not support, a timeout
out of bounds — and `stamp()` refuses with all of them at once instead of
letting a caller wait for a TSA that was never reachable.

## Permissions

Two abilities, checked in the library so no caller can route around them:

| ability | what it allows |
|---|---|
| `timestamp.stamp` | ask the TSA for a seal and store it |
| `timestamp.verify` | read the seals and verify their tokens |

They are **deny by default**: a project grants one by listing a group name, a
group level, or both. Being an administrator is not a grant.

```php
$config['timestamp_abilities'] = [
	'timestamp.stamp'  => ['groups' => [], 'level' => LEVEL_ADMIN],
	'timestamp.verify' => ['groups' => [], 'level' => LEVEL_ADMIN],
];
```

When `ixaya/manager-module-rbac` is installed (or any other resolver),
`timestamp_ability_resolver` takes over and the lists above stop being
consulted:

```php
$config['timestamp_ability_resolver'] = ['My_rbac_bridge', 'can'];
// receives (string $ability, int $user_id), returns bool; a resolver that
// throws denies.
```

## CLI

```bash
bin/cli_run.sh timestamp/tools/stamp /path/to/contract.pdf
bin/cli_run.sh timestamp/tools/verify 12
```

`stamp` hashes the file with the configured algorithm, asks the TSA, stores the
token and prints the seal as JSON. `verify` re-reads one seal, verifies it and
**exits 1** when the token no longer holds — what a cron or a wrapper script
checks.

Neither asks for a user: shell access is the authority for an unattended run, so
the row keeps `actor_id` null rather than naming somebody who was not there.

## REST

| route | method | ability | answer |
|---|---|---|---|
| `/timestamp/api/seals` | `GET` | `timestamp.verify` | one page of seals, each with its verdict |
| `/timestamp/api/seals/view?id=N` | `GET` | `timestamp.verify` | one seal, re-read and verified |
| `/timestamp/api/seals/stamp` | `POST` | `timestamp.stamp` | `201` with the stored seal, `502` when the TSA does not answer or refuses |

A browser session or an `X-API-KEY` both identify the caller. There is no route
that updates or deletes a seal, and none that accepts a token: a token is
produced by the TSA and only ever read back. `PUT`, `PATCH` and `DELETE` answer
`405`.

## The screen

`/timestamp/seals_panel` lists the seals — digest, date, who asked, and the
verdict each token gets on the way out of the database — and shows the TSA
configuration problems, if any, instead of pretending it can stamp. It is
read-only: a seal is evidence, and the token is never displayed.

## What verification does, and what it does not

`verify` answers whether the stored token still carries the digest the row says
it was stamped for:

- the token is parsed by `ixaya/rfc3161` (any byte changed inside the stamped
  data or inside the `TSTInfo` breaks the comparison or the parse);
- the token's `messageImprint` is compared with the stored digest, with the
  algorithm the row recorded, using a timing-safe comparison;
- the answer names the serial, the generation time and the policy the TSA
  granted.

It does **not** verify the CMS signature against the TSA's certificates — that
needs the TSA's chain, which this module deliberately does not custody. A byte
changed **only** inside the CMS signature block is therefore not detected here;
`openssl ts -verify -token_in … -CAfile <tsa-ca>` is the check for that, and the
stored token can be handed to it as it is.

## Requirements, and the one thing that is not published yet

- PHP `^8.3`, `ext-curl`, `ext-hash`.
- `ixaya/rfc3161`: the RFC 3161 client extracted from `Ixaya/openclockin`. **It
  is not on Packagist yet** — this module declares it in `require` and every
  measurement in the delivery was taken with a local `path` repository holding
  that client, exactly as `composer` would install it. Until the package is
  published, `composer require` of this module cannot resolve.
- That client comes from an AGPL-3.0 project and the header of each file says
  so; distributing it as `ixaya/rfc3161` under this module's MIT licence is a
  decision for the rights holder, not for this module.

## Tests

```bash
# the suite needs a project that has the module installed, and a database
export MGR_PROJECT_ROOT=/path/to/the/project
vendor/bin/phpunit -c vendor/ixaya/manager-module-timestamp/phpunit.xml
```

The suite runs against a **stored** RFC 3161 reply that a throwaway TSA signed
(`tests/fixtures/`, `openssl ts -reply`), so it needs no network and no
certificate: the vector is the witness. It covers the round trip byte for byte,
a token changed by one byte, a truncated token, a replaced digest, a TSA that is
down, a TSA that refuses, a reply that is not a `TimeStampResp`, a token that
seals another digest, both write paths of the append-only guard, the four
permission paths, and every configuration problem.

For a live proof with a real TSA, `tests/support/tsa_server.php` answers DER
queries with `openssl ts -reply`:

```bash
php -S 127.0.0.1:47123 tests/support/tsa_server.php &
TIMESTAMP_TSA_URL=http://127.0.0.1:47123/ bin/cli_run.sh timestamp/tools/stamp contract.pdf
```

## What this module does not do

No DER, no CMS parsing, no second RFC 3161 client. No custody of the TSA's
certificates or of its revocation data. No time-stamping service of its own
(Authoritative Time-Stamping) and no long-term archival format. Purging,
compaction or re-sealing a stored token is not offered either: the table has no
delete path by design.
