<?php

defined('BASEPATH') or exit('No direct script access allowed');

$lang['oidc_error_not_configured']       = 'Single sign-on is not configured on this installation.';
$lang['oidc_error_provider']             = 'The identity provider rejected the sign-in attempt.';
$lang['oidc_error_state']                = 'The sign-in attempt is no longer valid. Start again from the login page.';
$lang['oidc_error_malformed']            = 'The identity provider answered with a token this installation cannot read.';
$lang['oidc_error_algorithm']            = 'The identity provider signed the token with an algorithm this installation does not accept.';
$lang['oidc_error_signature']            = 'The token signature does not verify against the identity provider keys.';
$lang['oidc_error_issuer']               = 'The token was not issued by the configured identity provider.';
$lang['oidc_error_audience']             = 'The token was issued for another application.';
$lang['oidc_error_expired']              = 'The token has expired. Start the sign-in again.';
$lang['oidc_error_issued_in_future']     = 'The token is not valid yet. Check the server clock.';
$lang['oidc_error_nonce']                = 'The token does not belong to this sign-in attempt.';
$lang['oidc_error_token_endpoint']       = 'The identity provider did not deliver a usable token.';
$lang['oidc_error_userinfo']             = 'The identity provider could not confirm this account.';
$lang['oidc_error_discovery']            = 'The identity provider configuration could not be read.';
$lang['oidc_error_http']                 = 'The identity provider did not answer.';
$lang['oidc_error_email_missing']        = 'The identity provider sent no email address for this account.';
$lang['oidc_error_email_unverified']     = 'The identity provider has not verified this email address, so it cannot be matched to a local account.';
$lang['oidc_error_user_not_provisioned'] = 'This account has no user in this installation. Ask an administrator for access.';
$lang['oidc_error_user_inactive']        = 'This account is not active.';
$lang['oidc_error_session']              = 'The session could not be started.';
