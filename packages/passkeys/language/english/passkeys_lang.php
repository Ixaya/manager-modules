<?php

defined('BASEPATH') or exit('No direct script access allowed');

$lang['passkeys_register_title']       = 'Your passkeys';
$lang['passkeys_register_intro']       = 'A passkey signs you in without a password. The key stays on your device; this server keeps only its public half.';
$lang['passkeys_register_add']         = 'Add a passkey';
$lang['passkeys_register_name']        = 'Name for this key';
$lang['passkeys_register_name_help']   = 'Something you will recognize later, for example "Laptop Windows Hello".';
$lang['passkeys_register_empty']       = 'You have no passkeys yet.';
$lang['passkeys_register_done']        = 'Passkey registered.';
$lang['passkeys_register_remove']      = 'Remove';
$lang['passkeys_register_rename']      = 'Rename';
$lang['passkeys_register_created']     = 'Added';
$lang['passkeys_register_last_used']   = 'Last used';
$lang['passkeys_register_cloned']      = 'Flagged: this key was used from two places';
$lang['passkeys_login_title']          = 'Sign in with a passkey';
$lang['passkeys_login_intro']          = 'Use the key on this device. No username needed.';
$lang['passkeys_login_button']         = 'Use a passkey';
$lang['passkeys_login_username']       = 'Username';
$lang['passkeys_login_username_help']  = 'Optional: narrows the key the browser offers.';
$lang['passkeys_login_password']       = 'Password';
$lang['passkeys_login_password_button'] = 'Sign in with the password';
$lang['passkeys_login_password_step']  = 'Your key is verified. Enter your password to finish.';
$lang['passkeys_login_done']           = 'Signed in.';

$lang['passkeys_error_login_required']         = 'Sign in first.';
$lang['passkeys_error_credentials_required']   = 'Enter your username and password.';
$lang['passkeys_error_password_invalid']       = 'The username or the password is not correct.';
$lang['passkeys_error_passkey_required']       = 'This account has a passkey and this installation requires it. Use your passkey to sign in.';
$lang['passkeys_error_challenge_invalid']      = 'That challenge is no longer valid: it was already used or it expired. Try again.';
$lang['passkeys_error_ticket_invalid']         = 'The sign-in took too long. Start again with your passkey.';
$lang['passkeys_error_origin_mismatch']        = 'Your key cannot verify this domain. Open the panel at its usual address and try again.';
$lang['passkeys_error_relying_party_mismatch'] = 'Your key was registered for another site, so it cannot answer here.';
$lang['passkeys_error_credential_already_registered'] = 'This passkey is already registered.';
$lang['passkeys_error_credential_unknown']     = 'That passkey is not registered on this account.';
$lang['passkeys_error_credential_of_another_user'] = 'That passkey belongs to another account.';
$lang['passkeys_error_credential_malformed']   = 'The browser sent an incomplete passkey answer. Try again.';
$lang['passkeys_error_credential_invalid']     = 'The passkey answer could not be verified. Try again.';
$lang['passkeys_error_credential_not_found']   = 'That passkey is not on your account.';
$lang['passkeys_error_credential_not_stored']  = 'The passkey was verified but could not be saved. Try again.';
$lang['passkeys_error_user_verification_required'] = 'Your key did not confirm it is you (PIN or biometrics). Try again and complete that step.';
$lang['passkeys_error_algorithm_unsupported']  = 'This key uses a signature algorithm this installation does not accept.';
$lang['passkeys_error_attestation_invalid']    = 'The key could not prove where it came from, so registration was refused.';
$lang['passkeys_error_cloned_credential']      = 'This key was used from two places at once, so the sign-in was refused and the key was flagged. Check with an administrator.';
$lang['passkeys_error_user_inactive']          = 'The account is not active. An administrator must activate it.';
$lang['passkeys_error_session_failed']         = 'The key was verified but the session could not be opened. Try again.';
$lang['passkeys_error_configuration_incomplete'] = 'Passkeys are not configured on this installation: an administrator must set its address.';
$lang['passkeys_error_internal_error']         = 'The sign-in could not be completed. Try again or contact an administrator.';
