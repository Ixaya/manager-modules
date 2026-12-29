# ixaya/manager-module-saml

SAML 2.0 **Service Provider** for [Manager](https://github.com/Ixaya/Manager).
It lets a Manager installation accept logins from a corporate identity provider
(Entra ID, ADFS, Okta, Shibboleth, Keycloak) instead of, or next to, the
framework's user/password login.

`type: ixaya-manager-module` · `contract: 1` · MIT

## What it is, and what it is not

| | |
|---|---|
| Service Provider (this module) | ✔ |
| Identity Provider | ✘ — never |
| SCIM / user provisioning API | ✘ — a card of its own |
| 2FA / WebAuthn | ✘ — a card of its own |

## Signatures are not written here

XMLDSig is the part of SAML that is easy to get catastrophically wrong
(signature wrapping, reference confusion), so this module does not implement a
validator. It uses the maintained toolkit and only decides *policy*.

| Package | Declared here | Installed | License | Why |
|---|---|---|---|---|
| `onelogin/php-saml` | ✔ `require: ^4.6` | 4.6.0 | MIT | Response parsing, XMLDSig verification, metadata builder/validator, assertion decryption |
| `robrichards/xmlseclibs` | ✘ transitive | 4.0.2 | BSD-3-Clause | The XML signature/canonicalisation engine php-saml drives |
| `phpseclib/phpseclib` | ✘ transitive | 3.0.59 | MIT | RSA/OAEP key handling behind xmlseclibs |
| `paragonie/random_compat`, `paragonie/constant_time_encoding` | ✘ transitive | 9.99.100 / 3.1.5 | MIT | transitives of phpseclib |

**One direct requirement, four packages in the tree.** `composer.json` declares
exactly one dependency — `onelogin/php-saml ^4.6` — because that is the library
this module actually calls. `robrichards/xmlseclibs`, `phpseclib/phpseclib` and
the two `paragonie/*` packages are pulled in **by php-saml as transitives**:
they execute the XMLDSig verification, but declaring them here would pin
packages nobody calls directly and let the module drift from php-saml's own
compatibility range. Their resolved versions are recorded in the consumer's
`composer.lock`, and `composer show` on the installed tree lists them with the
versions above. None of the five is a framework dependency.

## Install

> **Not installable since 2026-12-26.** `onelogin/php-saml` 4.6.0 (latest)
> requires `robrichards/xmlseclibs ^4.0`, and every 3.x/4.x xmlseclibs release
> is blocked by a security advisory (`PKSA-8t27-w1tz-x58n` for `>=4.0.0,<5.0.3`,
> `PKSA-b8d5-f8d4-sfzq` and `PKSA-qm13-mzrz-mrcy` for `<4.0.0`); the fix ships
> only in xmlseclibs 5.0.3 and no php-saml release accepts it. Until one does,
> `composer require ixaya/manager-module-saml` fails on a clean project — use the
> framework's own user/password login, or `ixaya/manager-module-oidc` for SSO —
> and the CI harness skips this module (`tools/ci-consumer-project.sh`).

The repository is public, but the package is **not on Packagist yet** — that
publication is a human step, not something the module can do for you. Until it
happens Composer has to be told where the package lives, so register the
repository once in the project that also requires `ixaya/manager`:

```bash
composer config repositories.manager-module-saml vcs https://github.com/Ixaya/manager-module-saml
composer require ixaya/manager-module-saml:dev-release/0.1.0
```

`dev-release/0.1.0` is this module's released branch: the constraint pins the
commit that branch points at, and Composer pulls `onelogin/php-saml` and its
transitives from Packagist as usual. Once the package is published,
`composer require ixaya/manager-module-saml:^0.1` works on its own and the
`repositories` line can go. (Without either of the two, Composer answers
*"Could not find a matching version of package ixaya/manager-module-saml"* —
that is the missing registration, not a broken package.)

> **If Composer stops on `git@github.com: Permission denied (publickey)`**, that
> is GitHub's anonymous API rate limit (60 requests/hour per IP), not your
> credentials: Composer gives up on HTTPS and falls back to SSH. Either export
> `GITHUB_TOKEN`, or run `composer config use-github-api false` once and repeat
> the `require` — it then reads the repository with a plain `git clone` over
> HTTPS and needs no API quota at all.

**The module has to be where the loader looks.** In `ixaya/manager` 2.5.2 the
loader resolves module classes from `application/modules/<module>` only, and
the module registry (`modules enable` / `modules verify`) is still a framework
card, not a shipped command:

```bash
mkdir -p application/modules/saml
tar -C vendor/ixaya/manager-module-saml --exclude=.git -cf - . | tar -xf - -C application/modules/saml
```

Copied, not symlinked: the loader reads `application/modules`, and a VCS
install keeps its `.git` inside `vendor/`, which has no business in the app's
module tree.

Once the framework card lands, this line becomes the `modules enable saml` the
ticket expects. Nothing else changes.

Then:

```bash
# 1. this installation's own identity (see "Configuration")
export SAML_SP_BASE_URL="https://manager.example.com"
export SAML_IDP_METADATA_URL="https://idp.example.com/FederationMetadata/2007-06/FederationMetadata.xml"

# 2. the replay store
bin/cli_run.sh manager/tools/migrate

# 3. hand the IdP this installation's metadata
curl -sS "$SAML_SP_BASE_URL/saml/auth/metadata"
```

Routes served by the module (module/controller/method, as HMVC resolves them):

| Path | What |
|---|---|
| `/saml/auth/login` | starts an SP-initiated login (`?next=/path` is the RelayState) |
| `/saml/auth/acs` | Assertion Consumer Service (the IdP posts here) |
| `/saml/auth/metadata` | the SP EntityDescriptor the IdP administrator imports |

## Configuration

Every value comes from the environment (`mgr_env*`), with the module's
`config/saml.php` as the documented fallback. Nothing needs to be written into
a repo.

| Variable | Meaning |
|---|---|
| `SAML_SP_BASE_URL` | absolute origin of this installation; the default source of the EntityID and ACS URLs |
| `SAML_SP_ENTITY_ID` | EntityID published in the metadata (default: `<base>/saml/auth/metadata`) |
| `SAML_SP_ACS_URL` | Assertion Consumer Service URL (default: `<base>/saml/auth/acs`) |
| `SAML_SP_SLS_URL` | optional single-logout endpoint, published in the metadata only |
| `SAML_SP_X509CERT` | this SP's certificate: PEM inline or a readable path (required for encrypted assertions) |
| `SAML_SP_PRIVATE_KEY` | this SP's private key: PEM inline or a readable path |
| `SAML_SIGN_AUTHN_REQUESTS` | sign the AuthnRequest (HTTP-Redirect); needs the private key |
| `SAML_SIGNATURE_TARGET` | `assertion` (default), `response` or `both` |
| `SAML_WANT_ASSERTIONS_ENCRYPTED` | require `EncryptedAssertion` and decrypt it with the SP key |
| `SAML_REQUIRE_DESTINATION` | refuse a `Destination` that is not our ACS (default true) |
| `SAML_RELAX_DESTINATION` | accept a `Destination` that differs only in scheme/port |
| `SAML_IDP_METADATA_URL` | IdP metadata over HTTP (cached for `SAML_IDP_METADATA_CACHE_TTL`) |
| `SAML_IDP_METADATA_FILE` | IdP metadata from a file |
| `SAML_IDP_ENTITY_ID` | which entity to pick when the document is federation metadata |
| `SAML_ATTR_EMAIL` / `_NAME` / `_GROUPS` | attribute names to try, in order (config arrays; Entra claim URIs included by default) |
| `SAML_NAMEID_AS_EMAIL` | accept an `emailAddress` NameID when no mail attribute arrives (default true) |
| `SAML_GROUP_DENYLIST` / `SAML_GROUP_MAP` | drop IdP groups / rename IdP group → local group |
| `SAML_PROVISION_USERS` | create the local account on first login (default **off**) |
| `SAML_DEFAULT_GROUP` | local group every provisioned user joins |
| `SAML_DEFAULT_RELAY_STATE` | where a login lands when no usable RelayState arrived (default `/`) |
| `SAML_RELAY_STATE_HOSTS` | absolute URLs the IdP may send back as RelayState (local paths always allowed) |
| `SAML_REPLAY_GRACE` / `SAML_REPLAY_MAX_ROWS` | replay-store fallback window / hard row cap |

> **Metadata freshness.** The published EntityDescriptor carries `validUntil` =
> now + 48 h and `cacheDuration` = `PT604800S` (7 days): those are the toolkit's
> defaults (`Metadata::TIME_VALID` / `TIME_CACHED`, which `Settings::getSPMetadata()`
> applies) and this module exposes no knob for them. The route regenerates the
> document on every request, so a fetch is always fresh — but an IdP that keeps
> what it imported (Entra ID's manual metadata upload, ADFS) has to be refreshed,
> or the metadata re-imported, before those 48 hours run out. Raising the window
> means a configuration knob in a follow-up card, not editing the metadata by hand.

## Support matrix

Verified = exercised end to end against a real IdP or covered by a test in this
repository. "Documented limit" means it does not work and the module says so.

| Capability | State |
|---|---|
| SP-initiated login (HTTP-Redirect AuthnRequest, HTTP-POST Response) | ✔ verified |
| IdP-initiated login (no `InResponseTo`) | ✔ verified |
| `RelayState` round trip, both directions | ✔ verified; anything that is not a local path or an allow-listed host falls back to `SAML_DEFAULT_RELAY_STATE` (no open redirect) |
| Signed Assertion / signed Response / both (configurable) | ✔ verified — `saml_signature_target`; each of the three is covered by an acceptance test and an off-target rejection |
| XMLDSig verification, strict mode | ✔ always on, no switch |
| `Conditions`/`NotBefore`/`NotOnOrAfter`, `Audience`, `Destination`, `InResponseTo` | ✔ verified, each with its own rejection |
| Encrypted assertions (`WantAssertionsEncrypted`) | ✔ verified with AES-128-CBC + RSA-OAEP against SimpleSAMLphp |
| IdP metadata from URL / file / array, with cache | ✔ |
| Attribute mapping (NameID, mail, display name, groups) | ✔ |
| Anti-replay of assertion IDs (bounded, expiring store) | ✔ verified |
| Single logout (SLO) | ✘ **documented limit** — the metadata can publish `SAML_SP_SLS_URL` so an operator can point it somewhere, but no logout protocol is implemented; local logout stays the framework's |
| Signing the SP metadata | ✘ documented limit (unsigned metadata, like most installations) |
| Configuring the metadata `validUntil` / `cacheDuration` | ✘ documented limit — the toolkit's defaults (+48 h / 7 d) are published as-is; re-import before expiry |
| HTTP-Artifact binding, IdP discovery, Attribute Query | ✘ documented limit |
| Revoking a group locally when the IdP stops sending it | ✘ documented limit — groups are **added** on each login, never removed, so a local admin grant is never stripped by an IdP change |
| Creating local groups named by the IdP | ✘ by design — an unknown group name is logged and skipped; the operator creates the group once |

## The identity contract

Login produces the same result whoever authenticated the user, so the RBAC
resolver sees one shape and this module never grows a permission system of its
own. It adopts the interface the OIDC module (`t_faa9977e`) defines:

```php
$resolved = $saml_identity_lib->resolve($identity);
// ['user' => stdClass, 'linked' => bool, 'created' => bool, 'groups_added' => int]
```

`$identity` is the SAML-side mapping — NameID, e-mail, display name and the
matched attribute names — and `groups` are applied through Ion Auth
(`sync_groups()`), which is what `can()`/`level()` read. An inactive local
account is refused (`user_inactive`) instead of being logged in.

> **Pending alignment, one known difference.** The contract is defined once, in
> OIDC. `resolve()` already returns OIDC's exact four keys, and both modules
> apply groups the same way. What this module does *not* carry yet is OIDC's
> persistent `issuer`+`sub` link table: SAML matches the local account by
> e-mail and keeps the NameID as `external_id` in the assertion record. If the
> contract makes the link mandatory for both, that is a schema change to land
> in a follow-up card, not a second truth invented here.

## Tests

The suite runs inside the consuming project, against its test database:

```bash
MGR_PROJECT_ROOT="$PWD" vendor/bin/phpunit -c vendor/ixaya/manager-module-saml/phpunit.xml
```

It builds real Responses with a throwaway key pair and a real XMLDSig signature
(`tests/support/Saml_response_factory.php`), so the negative cases go through
the toolkit's validator rather than a mock:

| Case | Expected |
|---|---|
| signed assertion for this SP (`saml_signature_target = assertion`) | accepted |
| Response signed but assertion not, with `assertion` required | `invalid_signature` |
| Response signed, with `response` required | accepted |
| assertion signed but Response not, with `response` required | `invalid_signature` |
| both elements signed, with `both` required | accepted |
| only the assertion signed, with `both` required | `invalid_signature` |
| only the Response signed, with `both` required | `invalid_signature` |
| tampered assertion | `invalid_signature` |
| unsigned assertion | `invalid_signature` |
| assertion signed by a foreign key | `invalid_signature` |
| `Audience` of another SP | `wrong_audience` |
| `NotOnOrAfter` in the past | `assertion_expired` |
| `InResponseTo` this session never issued | `wrong_in_response_to` |
| `Destination` of another endpoint | `wrong_destination` |
| IdP-initiated (no `InResponseTo`) | accepted |
| failed `Status` | `status_not_success` |
| unencrypted assertion while encryption is required | `decryption_failed` |
| same assertion ID twice | `replayed_assertion` |
| replay store cap and expiry pruning | rows dropped, newest kept |

PHPStan (level 5) must be green:

```bash
vendor/bin/phpstan analyse -c vendor/ixaya/manager-module-saml/phpstan.neon --memory-limit=1G
```

## Verified end to end

Real IdP: **SimpleSAMLphp 2.5** as IdP (`exampleauth` user `ana`, signs with its
own key, optionally encrypts the assertion to this SP's certificate), Manager
2.5.2 as SP over the built-in PHP server. Keycloak was not available in this
environment (no Docker daemon, no JDK) and `samltest.id` is unreachable from it,
so the reference IdP is SimpleSAMLphp — a production IdP, not a mock.

```
1. anonymous session                 → {"logged_in":false}
2. GET /saml/auth/login?next=/saml-landing
   → 307 to the IdP, RelayState=%2Fsaml-landing
3. IdP login form (real credentials) → 200
4. POST credentials                  → IdP builds a signed assertion
5. POST /saml/auth/acs               → 303 to /saml-landing
6. session afterwards                → {"logged_in":true,"user_id":12,
                                        "email":"ana@example.test",
                                        "groups":["members","admins"]}
7. the same Response posted again    → 400 "The assertion answers a login
                                        request this session never made."
```

The encrypted pass produces an `EncryptedAssertion`
(`aes128-cbc` + `rsa-oaep-mgf1p`) and the same ACS accepts it. The
IdP-initiated pass (unsolicited Response signed with the IdP's own key) is
accepted and its replay is refused by the replay store. The published metadata
validates against the OASIS `saml-schema-metadata-2.0.xsd`.

## License

MIT — see `LICENSE`.

## Where this module is written

`saml` is developed in the modules monorepo, in `modules/saml` of
[Ixaya/manager-modules](https://github.com/Ixaya/manager-modules). This
repository is a mirror generated by that repository's split: a commit made here
is lost on the next release. Issues and code live in the monorepo.
