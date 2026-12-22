# ixaya/manager-module-oidc

Sign in to [Ixaya Manager](https://github.com/Ixaya/Manager) with any OpenID
Connect provider — Entra ID, Google Workspace, Okta, Keycloak, Auth0 — through
the authorization code flow with PKCE. The provider's groups land in the
`group`/`user_group` rows the framework already uses, so `MGR_Auth::can()` keeps
answering from the same RBAC module and no parallel permission system is born.

| | |
|---|---|
| package | `ixaya/manager-module-oidc`, `type: ixaya-manager-module` |
| module | `oidc` — the name its `module.json` declares |
| contract | `1` |
| framework | `manager: ^2.5` |
| tables | `oidc_identity` (prefix `oidc_`) |
| dependencies | `php ^8.3`, `ext-openssl`, `ext-curl` — **no third-party package** |

## What is in here

| Path | What it is |
|---|---|
| `module.json` | the manifest: contract v1 fields and the `oidc_` table prefix |
| `config/oidc.php` | every setting, resolved from `AUTH_OIDC_*` environment variables |
| `libraries/Oidc_client.php` | the protocol: discovery, PKCE, code exchange, id_token validation against the JWKS |
| `libraries/Oidc_identity.php` | claims → local user, plus the group claim applied through Ion Auth |
| `libraries/Oidc_signin.php` | the session-facing half: keeps the attempt, opens the Ion Auth session, translates a rejection |
| `controllers/Login.php` | `/oidc/login` — starts the flow |
| `controllers/Callback.php` | `/oidc/callback` — verifies the answer and signs in |
| `controllers/Logout.php` | `/oidc/logout` — local logout, then the provider's `end_session_endpoint` |
| `models/Oidc_identity_model.php` | the `issuer` + `subject` → local user mapping |
| `migrations/default/20261216000000_Oidc_identity.php` | `oidc_identity`, with its own `down()` |
| `language/{english,spanish}/oidc_lang.php` | every error message, in the installation's language |
| `tests/` | the protocol and identity cases, run against a booted project |
| `LICENSE` | MIT, Copyright (c) 2026 Ixaya |

## Install

```bash
composer require ixaya/manager-module-oidc
```

The package root **is** the module root: `module.json`, `controllers/`, `libraries/`
sit at the top of the package — the same tree a project keeps in
`application/modules/oidc/`. 2.5.x resolves a module by directory name under a
module location and still does not look in `vendor/`, so one link puts the package
where both the HMVC loader and `manager/tools` find it (this is the step
`tools/ci-consumer-project.sh` of the monorepo makes; it goes away with
`t_ebc96500`):

```bash
ln -sfn ../../vendor/ixaya/manager-module-oidc application/modules/oidc
```

```php
// application/config/modules.php — the registry decides what routes
$config['modules_registry'] = true;
$config['modules'] = [
	// …
	'oidc' => ['enabled' => true],
];
```

Then, from the project root:

```bash
bin/cli_run.sh manager/tools/modules verify oidc
bash bin/cli_run.sh manager/tools/migrate
```

`modules verify oidc` exits non-zero on any manifest problem, and `migrate`
creates `oidc_identity` and nothing else.

## Configuration

Nothing secret lives in the repository: every value comes from the environment,
the same way the rest of the framework is configured.

| Variable | Default | Meaning |
|---|---|---|
| `AUTH_OIDC_ISSUER` | — (required) | the issuer, e.g. `https://login.microsoftonline.com/<tenant>/v2.0`. The endpoints are read from `{issuer}/.well-known/openid-configuration` |
| `AUTH_OIDC_CLIENT_ID` | — (required) | the client registered at the provider |
| `AUTH_OIDC_CLIENT_SECRET` | empty | only for a confidential client; with PKCE the client may be public |
| `AUTH_OIDC_REDIRECT_URI` | `secure_url('oidc/callback')` | must match the provider's registered redirect URI exactly |
| `AUTH_OIDC_SCOPES` | `openid profile email` | |
| `AUTH_OIDC_EMAIL_CLAIM` | `email` | the claim that matches a local user |
| `AUTH_OIDC_GROUPS_CLAIM` | `groups` | the claim that carries the provider's groups (`groups`, `roles`, …) |
| `AUTH_OIDC_GROUP_MAP` | `{}` | JSON map `provider group → local group`, for realms whose group names are not the project's |
| `AUTH_OIDC_AUTO_PROVISION` | `false` | create a local user for an unknown, provider-verified email |
| `AUTH_OIDC_DEFAULT_GROUPS` | `members` | groups a provisioned user starts in |
| `AUTH_OIDC_POST_LOGOUT_REDIRECT` | empty | sent to the provider's `end_session_endpoint` |
| `AUTH_OIDC_CLOCK_LEEWAY` | `60` | seconds of tolerance on `exp`/`iat` |
| `AUTH_OIDC_HTTP_TIMEOUT` | `10` | seconds per request to the provider |

A project that needs a value the environment cannot express copies
`config/oidc.php` to `application/config/oidc.php`; the module reads the
project's copy first.

## What it enforces

The `id_token` is never trusted unverified. `Oidc_client::validate_id_token()`
does, in this order, and each failure is its own error:

1. **Shape** — a compact JWS, a JSON header and a JSON payload (`malformed`).
2. **Algorithm** — `RS256`/`RS384`/`RS512` only; `none` and everything else are
   refused by name (`algorithm`).
3. **Signature** — verified with `openssl_verify()` against the key the issuer
   publishes in its JWKS, selected by `kid` (`signature`). ES256 is not
   implemented in v1; a provider that signs with it is refused, not trusted.
4. **Issuer** — exactly the configured `AUTH_OIDC_ISSUER` (`issuer`).
5. **Audience** — `aud` must contain the client id, and when it carries several
   values `azp` must be this client (`audience`).
6. **Times** — `exp` in the past or `iat` in the future beyond the configured
   leeway (`expired`, `issued_in_future`).
7. **Nonce** — the one this attempt sent, compared with `hash_equals()` (`nonce`).
8. **Subject** — present, because it is the mapping key (`malformed`).

The authorization request also carries `state`, which the callback compares
against the attempt stored in the session (`state`) and consumes once, and a
PKCE `S256` challenge whose verifier never leaves the session.

A refusal reaches the page as a translated message with its own HTTP status —
401 for a rejected identity, 502 when the provider failed, 503 when the module is
not configured — and the diagnostic goes to the log. Never a 500.

When the `id_token` carries no email, the client completes the identity from the
provider's `userinfo_endpoint` (the same subject, verified), because several
providers keep identity claims there and send only `sub` in the token.

## Identity mapping

`issuer` + `sub` is the identity, stored in `oidc_identity`. On first sight the
email claim links the subject to an existing user; with
`AUTH_OIDC_AUTO_PROVISION=true` an unknown address becomes a new local user
(activated) in `AUTH_OIDC_DEFAULT_GROUPS`. An inactive local user is refused.

The email claim is only trusted to *link or create* an account when the token
does not carry `email_verified: false`. An explicit `false` is refused with
`email_unverified` — no link, no provisioning — because on a provider with open
registration the address alone would let anyone take over the local account that
owns it. An absent claim is treated as verified (see Decisions). Once the
`issuer` + `sub` link exists, the email claim plays no part in the sign-in, so a
provider that later stops verifying the address does not lock the user out.

The group claim is applied as Ion Auth memberships, after the optional
`AUTH_OIDC_GROUP_MAP`. A provider group that names no local group is logged at
`debug` and skipped — providers carry groups of their own realm. Nothing else is
written: the user row, its groups and the mapping are the only state, so
`MGR_Auth::can()` and `level()` answer exactly as they do for a password login.

## Using it

* Point the login link at `/oidc/login` (optionally `?return_to=/somewhere`,
  a local path only — an absolute URL is dropped, since it would be an open
  redirect).
* `/oidc/logout` closes the Ion Auth session and, when the provider publishes
  `end_session_endpoint`, sends the browser there with `id_token_hint`.
* Nothing is served on `/oidc/*` until the module is enabled in
  `application/config/modules.php`.

## Tests

The suite boots the consumer project's framework and uses its test database
(`.env.testing*`):

```bash
MGR_PROJECT_ROOT="$PWD" vendor/bin/phpunit -c vendor/ixaya/manager-module-oidc/phpunit.xml
vendor/bin/phpstan analyse -c vendor/ixaya/manager-module-oidc/phpstan.neon
```

The token cases mint real RSA signatures: "invalid signature" means a signature
from another key pair, and the JWKS the client reads is a real JWK built from
that key. The identity cases prove the group claim through the `rbac` module's
`can()`.

Those four `can()` cases — and the rest of `Oidc_identityTest` — call
`markTestSkipped` when the project cannot prove them, so a short run is not a
green run. With the module's own `oidc_identity` table or the `rbac` module's
`permission` table missing, all eleven identity cases skip and PHPUnit prints
`Tests: 30, Assertions: 51, Skipped: 11.` If both tables are there but
`application/modules/rbac` is not (the module was unmigrated/removed), only the
four `can()` cases skip and it prints
`Tests: 30, Assertions: 88, Skipped: 4.` A full fixture prints
`OK (30 tests, 95 assertions)`. Neither short run proves anything about
`can()`. The count is the check — read it, do not skim it.

## What this module does not do

SAML, TOTP/2FA, WebAuthn/passkeys, magic links, social sign-in and SCIM
provisioning are deliberately out of scope. It does not touch `user`, `group`,
`user_group` or `user_key` beyond the writes Ion Auth already owns, and it does
not add a permission system: groups go in, `MGR_Auth` decides.

## Decisions

- **No JWT library.** Verification is `openssl_verify()` plus a JWK→PEM
  conversion, because the framework's JWT dependency (`adhocore/jwt`) is a
  *suggest*, only used for websocket auth, and still would not cover JWKS
  selection or `aud`/`iss`/`nonce`. Adding it would grow every consumer's
  dependency tree for nothing.
- **RS\* only in v1.** RSA is what Keycloak, Entra ID, Google and the Duende
  demo sign with. ES256 needs DER re-encoding of the raw `r||s` signature and is
  its own card.
- **State in the session, not in a table.** The attempt lives for one redirect;
  a session key is the smallest thing that survives exactly that long.
- **`email_verified` is read, and absence is accepted.** An explicit `false`
  refuses the link and the provisioning; a token without the claim is treated as
  an address the provider vouches for. The module cannot tell "not verified"
  from "not stated", and refusing on absence would deny every installation
  behind a provider that leaves the claim out — so the only unambiguous signal
  is the one acted on. An installation that needs the strict rule can make the
  claim mandatory at the provider (Entra ID, Keycloak, Okta and Auth0 all can).
- **The session id rotates at sign-in**, with the same
  `$this->session->sess_regenerate(false)` the framework's password route calls
  for the same reason (session fixation). `false` keeps the rest of the session
  intact, which is where the `id_token_hint` for logout is stored afterwards.
- **`localhost` and `127.0.0.1` are exempt from the https requirement** on the
  issuer's endpoints, so a reference provider can run on loopback during
  development. The configured issuer still has to match the token exactly, and
  production endpoints are https.

## Where this module is written

`oidc` is developed in the modules monorepo, in `packages/oidc` of
[Ixaya/manager-modules](https://github.com/Ixaya/manager-modules). This
repository is a mirror generated by that repository's split: a commit made here
is lost on the next release. Issues and code live in the monorepo.
