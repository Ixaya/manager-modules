<?php

defined('BASEPATH') or exit('No direct script access allowed');

$lang['saml_error_invalid_signature']      = 'The SAML Response is not signed by the configured identity provider key, or the signature does not cover the Assertion. Login refused.';
$lang['saml_error_wrong_audience']         = 'The assertion was issued for another Service Provider (its Audience is not this installation). Login refused.';
$lang['saml_error_assertion_expired']      = 'The assertion is no longer valid: its validity window has passed. Sign in again to obtain a new one.';
$lang['saml_error_assertion_not_yet_valid'] = 'The assertion is not valid yet: its validity window has not started. Check the clock of this server.';
$lang['saml_error_wrong_in_response_to']   = 'The assertion answers a login request this session never made. Start the login again from this site.';
$lang['saml_error_wrong_destination']      = 'The assertion was addressed to another endpoint of this Service Provider. Check the Assertion Consumer Service URL published in the metadata.';
$lang['saml_error_replayed_assertion']     = 'This assertion had already been used. Sign in again to obtain a new one.';
$lang['saml_error_decryption_failed']      = 'The assertion could not be decrypted with the configured key, or it arrived unencrypted while encryption is required.';
$lang['saml_error_status_not_success']     = 'The identity provider did not authenticate the user: the Response carries a failure status.';
$lang['saml_error_invalid_response']       = 'The SAML Response is malformed or does not follow the SAML 2.0 protocol.';
$lang['saml_error_identity_mapping_failed'] = 'The identity provider authenticated the user but sent no usable e-mail address for the configured attributes.';
$lang['saml_error_provisioning_disabled']  = 'There is no account for that e-mail in this installation and automatic account creation is disabled. Ask an administrator to create it.';
$lang['saml_error_idp_metadata_unavailable'] = 'The identity provider metadata could not be loaded. Check the configured URL or file.';
$lang['saml_error_configuration_incomplete'] = 'The SAML configuration of this installation is incomplete: an administrator must review it before anyone can sign in.';
$lang['saml_error_user_inactive']       = 'The local account exists but is not active. An administrator must activate it before it can sign in through the identity provider.';
$lang['saml_error_session_failed']         = 'The user was authenticated but the session could not be opened. Try again or contact an administrator.';
