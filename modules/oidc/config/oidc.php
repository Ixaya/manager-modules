<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| OpenID Connect (module oidc)
| -------------------------------------------------------------------------
| Every value comes from the environment, like the rest of the framework.
| AUTH_OIDC_ISSUER is the only URL an operator has to know: the endpoints are
| read from {issuer}/.well-known/openid-configuration.
|
| No secret belongs in the code. AUTH_OIDC_CLIENT_SECRET is optional: with PKCE
| the client can be public, which is what the module uses by default.
*/

$config['oidc_issuer']          = mgr_env('AUTH_OIDC_ISSUER', '');
$config['oidc_client_id']       = mgr_env('AUTH_OIDC_CLIENT_ID', '');
$config['oidc_client_secret']   = mgr_env('AUTH_OIDC_CLIENT_SECRET', '');
$config['oidc_redirect_uri']    = mgr_env('AUTH_OIDC_REDIRECT_URI', '');
$config['oidc_scopes']          = mgr_env('AUTH_OIDC_SCOPES', 'openid profile email');

// Claims: which one identifies the email, which one carries the groups the
// rbac module reads (group.name is what role_permission.role matches).
$config['oidc_email_claim']     = mgr_env('AUTH_OIDC_EMAIL_CLAIM', 'email');
$config['oidc_groups_claim']    = mgr_env('AUTH_OIDC_GROUPS_CLAIM', 'groups');
$config['oidc_group_map']       = mgr_env_json('AUTH_OIDC_GROUP_MAP', []);
$config['oidc_auto_provision']  = mgr_env_bool('AUTH_OIDC_AUTO_PROVISION', false);
$config['oidc_default_groups']  = mgr_env_array('AUTH_OIDC_DEFAULT_GROUPS', ['members']);

$config['oidc_post_logout_redirect'] = mgr_env('AUTH_OIDC_POST_LOGOUT_REDIRECT', '');
$config['oidc_clock_leeway']    = mgr_env_int('AUTH_OIDC_CLOCK_LEEWAY', 60);
$config['oidc_http_timeout']    = mgr_env_int('AUTH_OIDC_HTTP_TIMEOUT', 10);
