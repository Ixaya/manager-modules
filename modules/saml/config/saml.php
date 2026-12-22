<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
|--------------------------------------------------------------------------
| SAML 2.0 Service Provider
|--------------------------------------------------------------------------
|
| Every value can come from the environment, so a container never needs a
| config file carrying secrets: the environment wins and the literal here is
| only the fallback.
|
| The identity provider is described by its metadata, never by hand-picked
| URLs: point saml_idp_metadata_url (or saml_idp_metadata_file) at its
| EntityDescriptor. An entity ID typed by hand that no longer matches the
| IdP's is the classic way a working installation breaks months later.
|
*/

/*
|--------------------------------------------------------------------------
| This Service Provider
|--------------------------------------------------------------------------
|
| The ACS and metadata URLs must be absolute, because the IdP compares
| Destination and Audience against the very strings we publish.
|
*/

// EntityID published in the metadata. Defaults to the metadata route.
$config['saml_sp_entity_id'] = mgr_env('SAML_SP_ENTITY_ID');

// Where the IdP posts the Response.
$config['saml_sp_acs_url'] = mgr_env('SAML_SP_ACS_URL');

// Optional single logout endpoint. Unused by this version (see README), kept
// so the metadata it publishes is complete for an operator who configures it.
$config['saml_sp_sls_url'] = mgr_env('SAML_SP_SLS_URL');

// Absolute origin of the installation, used when building the URLs above.
$config['saml_sp_base_url'] = mgr_env('SAML_SP_BASE_URL');

// X.509 material, inline PEM or a path to a readable file. The certificate is
// what the IdP encrypts assertions to; the key signs and decrypts.
$config['saml_sp_x509cert'] = mgr_env('SAML_SP_X509CERT');
$config['saml_sp_private_key'] = mgr_env('SAML_SP_PRIVATE_KEY');

// Sign the AuthnRequest (HTTP-Redirect binding). Requires a private key.
$config['saml_sign_authn_requests'] = mgr_env_bool('SAML_SIGN_AUTHN_REQUESTS', false);

/*
|--------------------------------------------------------------------------
| What must be signed
|--------------------------------------------------------------------------
|
| assertion — the Assertion element carries an XMLDSig signature (most IdPs)
| response  — the Response element does
| both      — the two are required
|
| The choice is the operator's, not a default we hide: a Response signed but
| with a swapped Assertion is exactly what signature wrapping exploits.
|
*/

$config['saml_signature_target'] = mgr_env('SAML_SIGNATURE_TARGET', 'assertion');

// Require the assertion to arrive encrypted (WantAssertionsEncrypted). The IdP
// encrypts to the certificate above, so this needs the private key as well.
$config['saml_want_assertions_encrypted'] = mgr_env_bool('SAML_WANT_ASSERTIONS_ENCRYPTED', false);

// Refuse a Response whose Destination is not our ACS URL.
$config['saml_require_destination'] = mgr_env_bool('SAML_REQUIRE_DESTINATION', true);

// Accept a Destination that differs only in scheme/port (TLS terminated upstream).
$config['saml_relax_destination_validation'] = mgr_env_bool('SAML_RELAX_DESTINATION', false);

/*
|--------------------------------------------------------------------------
| Identity provider metadata
|--------------------------------------------------------------------------
|
| One of the three, in this order: saml_idp_metadata (array, already parsed),
| saml_idp_metadata_url (fetched, cached for saml_idp_metadata_cache_ttl
| seconds) or saml_idp_metadata_file.
|
*/

$config['saml_idp_metadata'] = null;
$config['saml_idp_metadata_url'] = mgr_env('SAML_IDP_METADATA_URL');
$config['saml_idp_metadata_file'] = mgr_env('SAML_IDP_METADATA_FILE');

// Required only when the document describes several entities (federation
// metadata): the entityID to pick from it.
$config['saml_idp_entity_id'] = mgr_env('SAML_IDP_ENTITY_ID');
$config['saml_idp_metadata_cache_ttl'] = mgr_env_int('SAML_IDP_METADATA_CACHE_TTL', 3600);
$config['saml_idp_metadata_cache_file'] = mgr_env('SAML_IDP_METADATA_CACHE');

/*
|--------------------------------------------------------------------------
| Attribute mapping
|--------------------------------------------------------------------------
|
| The first name that resolves wins, in order. An IdP that sends the groups
| claim under a different URI is a config change, not a code change.
|
| The resolved identity is the same contract the OIDC module feeds to the
| RBAC resolver: external id, e-mail, display name and group names.
|
*/

$config['saml_attr_email'] = [
	'mail',
	'email',
	'emailAddress',
	'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress',
];
$config['saml_attr_name'] = [
	'displayName',
	'name',
	'cn',
	'http://schemas.microsoft.com/ws/2008/06/identity/claims/displayname',
];
$config['saml_attr_groups'] = [
	'groups',
	'roles',
	'memberOf',
	'http://schemas.microsoft.com/ws/2008/06/identity/claims/groups',
];

// Accept an e-mailAddress NameID when the IdP sends no mail attribute.
$config['saml_nameid_as_email'] = mgr_env_bool('SAML_NAMEID_AS_EMAIL', true);

// Groups the IdP sends that must not become local groups (e.g. everyone).
$config['saml_group_denylist'] = [];

/*
|--------------------------------------------------------------------------
| Local account
|--------------------------------------------------------------------------
|
| No account is created behind the operator's back: with this off, an SSO
| login for an unknown e-mail is refused with its own message.
|
*/

$config['saml_provision_users'] = mgr_env_bool('SAML_PROVISION_USERS', false);

// Local group every provisioned or logging-in user joins (null: the framework's
// default group applies).
$config['saml_default_group'] = mgr_env('SAML_DEFAULT_GROUP');

// IdP group name => local group name, for IdPs that send opaque identifiers.
$config['saml_group_map'] = [];

// Where an SSO login lands when the request carried no usable RelayState. A
// relative path; anything that is not one is refused, never followed.
$config['saml_default_relay_state'] = mgr_env('SAML_DEFAULT_RELAY_STATE', '/');

// Absolute URLs the IdP may send back as RelayState, on top of local paths.
$config['saml_relay_state_hosts'] = [];

/*
|--------------------------------------------------------------------------
| Replay protection
|--------------------------------------------------------------------------
|
| Every accepted Assertion ID is remembered until it expires. The store is a
| table with a unique hash, pruned on write and capped so a hostile IdP cannot
| grow it without bound.
|
*/

$config['saml_replay_grace'] = mgr_env_int('SAML_REPLAY_GRACE', 300);
$config['saml_replay_max_rows'] = mgr_env_int('SAML_REPLAY_MAX_ROWS', 5000);
