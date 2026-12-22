<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
|--------------------------------------------------------------------------
| Passkeys (WebAuthn)
|--------------------------------------------------------------------------
|
| The environment wins over every literal here, so a container never needs a
| configuration file of its own. Origin and Relying Party ID are derived from
| CF_HOST unless an operator overrides them, and they must agree with what the
| browser sees: a mismatch is exactly what makes a key refuse to verify.
|
*/

/*
|--------------------------------------------------------------------------
| Policy
|--------------------------------------------------------------------------
|
| second_factor: a user who owns a passkey still needs the password, and the
|                passkey alone opens nothing (default: no new door).
| primary:       the passkey alone signs in.
|
| A user with no passkey keeps signing in with the password, in both modes.
|
*/
$config['passkeys_mode'] = mgr_env('PASSKEYS_MODE', 'second_factor');

// required asks the authenticator for user verification (PIN, biometrics) and
// refuses an assertion without it; preferred accepts the key either way.
$config['passkeys_user_verification'] = mgr_env('PASSKEYS_USER_VERIFICATION', 'required');

// Seconds a challenge stays usable. It is single use whatever this says.
$config['passkeys_challenge_ttl'] = mgr_env_int('PASSKEYS_CHALLENGE_TTL', 120);

// Milliseconds the browser may wait for the authenticator.
$config['passkeys_timeout'] = mgr_env_int('PASSKEYS_TIMEOUT', 120000);

/*
|--------------------------------------------------------------------------
| Relying Party
|--------------------------------------------------------------------------
|
| Blank rp_id/origin are read from CF_HOST. Set both explicitly when the panel
| is served from a host that differs from the configured one.
|
*/
$config['passkeys_rp_name'] = mgr_env('PASSKEYS_RP_NAME', 'Manager');
$config['passkeys_rp_id'] = mgr_env('PASSKEYS_RP_ID', '');
$config['passkeys_origin'] = mgr_env('PASSKEYS_ORIGIN', '');

// required makes the credential discoverable, which is what lets the login
// form work without a username. preferred keeps the provider's own default.
$config['passkeys_resident_key'] = mgr_env('PASSKEYS_RESIDENT_KEY', 'required');

// COSE algorithm identifiers offered to the authenticator. -7 ES256, -257
// RS256 and -8 EdDSA cover every platform provider and the common security
// keys; -35/-36 and -258/-259 are the wider ECDSA and RSA families.
$config['passkeys_algorithms'] = mgr_env_array('PASSKEYS_ALGORITHMS', [-7, -257, -8, -35, -36, -258, -259]);

// A cloned credential is always refused; this is the second, louder signal.
$config['passkeys_clone_alert'] = mgr_env_bool('PASSKEYS_CLONE_ALERT', true);
