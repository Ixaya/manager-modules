<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * base64url and the derived values the tables key on.
 *
 * WebAuthn carries binary ids as base64url without padding; every column that
 * stores one stores this form, and the fixed-width lookup columns hold its
 * sha256 so the unique index has the same size on every engine.
 */

if (!function_exists('passkeys_b64url_encode')) {
	function passkeys_b64url_encode(string $raw): string
	{
		return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
	}
}

if (!function_exists('passkeys_b64url_decode')) {
	function passkeys_b64url_decode(string $encoded): string
	{
		$decoded = base64_decode(strtr(trim($encoded), '-_', '+/'), true);

		return is_string($decoded) ? $decoded : '';
	}
}

if (!function_exists('passkeys_credential_hash')) {
	function passkeys_credential_hash(string $credential_id): string
	{
		return hash('sha256', passkeys_b64url_decode($credential_id));
	}
}

if (!function_exists('passkeys_user_handle')) {
	/**
	 * The opaque 16-byte handle an authenticator stores with the credential.
	 *
	 * Deterministic, so a credential found by id leads back to its user without
	 * a second table, and short enough for the 64-byte WebAuthn limit.
	 */
	function passkeys_user_handle(int|string $user_id): string
	{
		return passkeys_b64url_encode(substr(hash('sha256', 'passkeys:user:' . $user_id, true), 0, 16));
	}
}
