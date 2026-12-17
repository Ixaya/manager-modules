# ixaya/manager-module-passkeys

Passkeys (WebAuthn) for [Manager](https://github.com/Ixaya/Manager): a user
registers a key once and then signs in with it — with a username or without one
— as a **second factor** next to the password or as the **primary** login.

`type: ixaya-manager-module` · `contract: 1` · MIT

## What it is, and what it is not

| | |
|---|---|
| Passkey registration, several keys per user, named and dated | ✔ |
| Sign-in with a passkey, discoverable (no username typed) | ✔ |
| Server-side verification of challenge, origin, rpId, flags and counter | ✔ |
| Configurable policy: second factor (default) or primary login | ✔ |
| Same user, same groups, same `can()` as the password route | ✔ |
| TOTP | ✘ — a card of its own; still needed for whoever holds no key |
| Recovery codes | ✘ |
| Attested / enterprise attestation (metadata service, AAGUID allow-lists) | ✘ — `attestation: none` is requested |
| Credential sync between devices | ✘ — that is the key provider's job, not the server's |

## The cryptography is not written here

Signature verification, CBOR/COSE parsing, attestation statements and the
base64url of the ceremony are the parts of WebAuthn that are easy to get
catastrophically wrong, so this module implements none of them. It composes a
maintained library's ceremony and decides only *policy*.

Measured on 2026-12-16, each library installed alone in an empty project:

| | `web-auth/webauthn-lib` | `lbuchs/webauthn` |
|---|---|---|
| Latest | **5.3.19** | v2.2.0 |
| License | MIT | MIT |
| Packages pulled in | 33 | **1** |
| Installed size | 11 MB | **2.0 MB** |
| PHP files | 1442 | **25** |
| PHP floor | >= 8.2 | >= 8.0 |
| Signature algorithms | ES256/ES256K/ES384/ES512, RS1/RS256/384/512, PS256/384/512, Ed25519/Ed448, ML-DSA 44/65/87 | ES256, RS256, EdDSA |
| Attestation formats | none, packed, fido-u2f, tpm, android-key, apple (+ compound) | none, packed, fido-u2f, tpm, android-key, android-safetynet, apple |
| Ceremony checks | one named step per W3C check (challenge, origin, rpId hash, UP, UV, algorithm, attestation, signature, counter) | one 714-line file doing all of it |
| Counter / clone detection | pluggable `CounterChecker`, default throws | built in |
| Extra | FIDO metadata service, PSR-3/PSR-14 seams | none |

**Chosen: `web-auth/webauthn-lib` 5.3.19.** The smaller library is a tenth of the
weight and would cover the keys this card measures, but the weight is not the
binding constraint on a server that already ships a PHP framework: 11 MB and 33
packages buy the algorithm families a mixed fleet actually presents (ES384/512,
RSA-PSS, Ed25519, and the post-quantum ML-DSA already in COSE), every attestation
format in the specification, and — decisively — a ceremony assembled from the
specification's own named steps, so the code here *composes* `CheckOrigin`,
`CheckRelyingPartyIdIdHash`, `CheckUserVerification`, `CheckSignature` and
`CheckCounter` instead of re-implementing the order in which they must run. The
library is maintained by the web-auth organisation, which is the PHP
implementation the FIDO2 conformance material tracks.

**One direct requirement, and its transitives live in the consumer's lock file.**
`composer.json` declares exactly `web-auth/webauthn-lib: 5.3.19`; the
`web-auth/cose-lib`, `spomky-labs/cbor-php`, `spomky-labs/pki-framework`,
`symfony/*`, `psr/*` and `paragonie/*` packages arrive as transitives. None of
them is a framework dependency, and the framework's `composer.json` is not
touched.

## Install

The repository is public and carries the `0.1.2` tag, but the package is
**not on Packagist yet** — that publication is a human step. Until it happens
Composer has to be told where the package lives:

```bash
composer config repositories.manager-module-passkeys vcs https://github.com/Ixaya/manager-module-passkeys.git
composer require ixaya/manager-module-passkeys:^0.1
```

That pulls `web-auth/webauthn-lib` and its transitives from Packagist as usual.
Once the package is published, the `repositories` line can go.

**The module has to be where the loader looks.** In `ixaya/manager` 2.5.2 the
loader resolves module classes from `application/modules/<module>` only, and
`modules enable` / `modules verify` are not commands of that release
(`manager/tools/help` lists neither; the registry is a framework card):

```bash
mkdir -p application/modules/passkeys
tar -C vendor/ixaya/manager-module-passkeys --exclude=.git -cf - . | tar -xf - -C application/modules/passkeys
```

Copied, not symlinked: a VCS install keeps its `.git` inside `vendor/`, which
has no business in the application's module tree.

A framework that ships the contract-v1 registry (it is not in 2.5.2) turns the
copy into a declared, checkable activation in the project's own
`application/config/modules.php`:

```php
$config['modules_registry'] = true;

$config['modules'] = [
	'manager'  => ['enabled' => true],
	'passkeys' => ['enabled' => true],
];
```

and then `bin/cli_run.sh manager/tools/modules verify passkeys` answers
`0 error(s)`.

Then the schema, and the two settings that must match this installation:

```bash
export PASSKEYS_RP_ID="manager.example.com"     # the domain the key is bound to
export PASSKEYS_ORIGIN="https://manager.example.com"
bin/cli_run.sh manager/tools/migrate
```

## Policy

| `config/passkeys.php` | Env | Default | Meaning |
|---|---|---|---|
| `passkeys_mode` | `PASSKEYS_MODE` | `second_factor` | `second_factor`: a key holder still needs the password; `primary`: the key alone signs in |
| `passkeys_user_verification` | `PASSKEYS_USER_VERIFICATION` | `required` | Ask for PIN/biometrics and refuse an assertion without them |
| `passkeys_resident_key` | `PASSKEYS_RESIDENT_KEY` | `required` | Discoverable credentials; what makes the no-username login work |
| `passkeys_challenge_ttl` | `PASSKEYS_CHALLENGE_TTL` | `120` | Seconds an issued challenge stays usable — it is single use regardless |
| `passkeys_timeout` | `PASSKEYS_TIMEOUT` | `120000` | Milliseconds the browser may wait for the key |
| `passkeys_rp_id` | `PASSKEYS_RP_ID` | host of `CF_HOST` | The domain the credential is bound to (a host, never a URL) |
| `passkeys_origin` | `PASSKEYS_ORIGIN` | `CF_HOST` | Scheme + host + port the browser reports |
| `passkeys_algorithms` | `PASSKEYS_ALGORITHMS` | `-7,-257,-8,-35,-36,-258,-259` | COSE algorithms offered |

**Second factor (default).** The password alone does not open a session for a
user who owns a key, and neither does the key alone: the assertion leaves a
single-use ticket behind and the password completes it, in that order. A user
who owns **no** key keeps signing in exactly as before — that is what stops this
policy from locking anyone out.

The ticket is one more row of `passkey_challenge`: `Passkey_challenge::issue_ticket()`
inserts it with `purpose = 'second_factor'`, `challenge_hash = sha256('ticket' . $token)`
and the same expiry, and `claim_ticket()` claims it exactly once with a
compare-and-set on `consumed_at` — the mechanism the challenges already use.
There is no table of its own; `passkey_credential` and `passkey_challenge` are
the module's whole schema (0.1.2 drops the unused `passkey_second_factor` table
that 0.1.1 created).

**Primary.** The assertion opens the session by itself, discoverable or with a
username. The password still works: nothing here turns the password into
something mandatory, or the other way round.

## Endpoints

REST (API key in `X-API-KEY`, or open where noted), module `passkeys`, controller `api`:

| Route | Auth | Body |
|---|---|---|
| `POST passkeys/api/register_options` | key | — |
| `POST passkeys/api/register` | key | `challenge_id`, `credential`, `name` |
| `GET passkeys/api/credentials` | key | — |
| `POST passkeys/api/rename` | key | `id`, `name` |
| `POST passkeys/api/delete` | key | `id` |
| `POST passkeys/api/login_options` | open | `username` (optional) |
| `POST passkeys/api/login` | open | `challenge_id`, `credential`, `username` (optional), `device_uuid` |
| `POST passkeys/api/password` | open | `username`, `password`, `ticket` (optional) |

The panel screens use the session instead, and the same library:

| Route | What it is |
|---|---|
| `passkeys/panel/login` | Sign-in screen: a key, or the password for whoever has none |
| `passkeys/panel/register` | Manage your own keys: add, rename, remove, see the last use and any flagged key |

The views are plain HTML and the browser's own `navigator.credentials`: no UI
framework, no new build step. A project with its own design system restyles
`views/login.php` and `views/register.php` and touches no endpoint.

## What the server checks, and where

| Check | Owner |
|---|---|
| Challenge is the one this server issued, once, inside its window | `passkey_challenge` (hashed, claimed with a compare-and-set on `consumed_at`) |
| `origin` is the configured one | library `CheckOrigin` / `CheckAllowedOrigins` |
| `rpId` hash matches | library `CheckRelyingPartyIdIdHash` |
| `type` is `webauthn.create` / `webauthn.get`, `challenge` echoes ours | library `CheckClientDataCollectorType`, `CheckChallenge` |
| Flags: user present, user verified per policy, backup bits consistent | library `CheckUserWasPresent`, `CheckUserVerification`, `CheckBackupBitsAreConsistent` |
| Signature over `authData ‖ sha256(clientDataJSON)` | library `CheckSignature` with the module's algorithm manager |
| Counter grows, or the key is cloned | `Passkeys_counter_checker` (marks the row, logs, refuses) |
| The credential belongs to the user who is signing in | `Passkeys_login_lib` (`credential_of_another_user`) |

A counter that does not grow is refused **and** flagged: `passkey_credential.cloned_at`
is stamped, the panel shows it, and an `error` line is logged. Both zeroes are
allowed, as the specification says, because platform providers may keep the
counter at 0 for the credential's whole life.

## Identity: the same user, not a second one

A passkey row points at `user.id`. Signing in with a key resolves that row and
opens the session with the framework's own `set_session()`, so groups, levels
and the RBAC module's `can()` see exactly the user the password route would have
resolved. No parallel identity table, no shadow user, no second permission
system. (`passkey_credential.user_id` carries a foreign key to `user.id` with
`ON DELETE CASCADE`.)

## Tests and gates

```bash
# from the project that installed the module
MGR_PROJECT_ROOT=$PWD vendor/bin/phpunit -c vendor/ixaya/manager-module-passkeys/phpunit.xml
vendor/bin/phpstan analyse -c vendor/ixaya/manager-module-passkeys/phpstan.neon
```

The suite runs the real ceremonies against a software ES256 authenticator
(`tests/support/Software_authenticator.php`) and covers, each with its own
refusal: a reused challenge, an expired challenge, a foreign origin, a foreign
relying party, a counter that goes backwards, a credential of another user, a
key registered twice, a key without user verification, plus both policies and
the user with no key at all.

## Where this module is written

`passkeys` is developed in the modules monorepo, in `packages/passkeys` of
[Ixaya/manager-modules](https://github.com/Ixaya/manager-modules). This
repository is a mirror generated by that repository's split: a commit made here
is lost on the next release. Issues and code live in the monorepo.
