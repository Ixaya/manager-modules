<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Passkeys_exception.php';
require_once __DIR__ . '/Passkeys_ceremony_lib.php';

/**
 * Signing in with a passkey, with or without a username, under either policy.
 *
 * `primary` opens the session from the assertion alone. `second_factor` leaves
 * a single-use ticket behind and asks for the password: the passkey alone opens
 * nothing, and the password alone does not either, for a user who owns one.
 * Whoever has no passkey keeps signing in exactly as before.
 */
class Passkeys_login_lib
{
	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();
		$this->CI->load->library([
			'passkeys/passkeys_settings_lib',
			'passkeys/passkeys_ceremony_lib',
			'ion_auth',
		]);
		$this->CI->load->model([
			'passkeys/passkey_credential',
			'passkeys/passkey_challenge',
		]);
	}

	/**
	 * The request options for a sign-in.
	 *
	 * A username narrows the list to that user's credentials; leaving it out is
	 * the discoverable case, where the authenticator answers with the credential
	 * it holds for this Relying Party. An unknown username gets the same shape
	 * as a known one, so the endpoint cannot be used to enumerate accounts.
	 *
	 * @return array{challenge_id: int|string, publicKey: array<string,mixed>, discoverable: bool}
	 */
	public function options(?string $username = null): array
	{
		$user_id = $username === null ? null : $this->user_id_for($username);
		$ids     = $user_id === null ? [] : $this->CI->passkey_credential->ids_for_user($user_id);

		$challenge = random_bytes(Passkeys_ceremony_lib::CHALLENGE_BYTES);
		$options   = $this->CI->passkeys_ceremony_lib->request_options($challenge, $ids);

		$payload = json_decode($this->CI->passkeys_ceremony_lib->options_json($options), true);

		$this->CI->passkey_challenge->prune();

		$id = $this->CI->passkey_challenge->remember(
			'authentication',
			$user_id,
			$challenge,
			is_array($payload) ? $payload : [],
			$this->CI->passkeys_settings_lib->challenge_ttl()
		);

		return [
			'challenge_id' => $id,
			'publicKey'    => is_array($payload) ? $payload : [],
			'discoverable' => $ids === [],
		];
	}

	/**
	 * Verifies the assertion and resolves who signed in.
	 *
	 * @param array<string,mixed> $credential The credential the browser posted.
	 *
	 * @return array{user: object, credential_id: string, counter: int}
	 * @throws Passkeys_exception On any refusal.
	 */
	public function verify(int|string $challenge_id, array $credential, ?string $username = null): array
	{
		try {
			$row = $this->CI->passkey_challenge->claim($challenge_id, 'authentication', null);
		} catch (RuntimeException $exception) {
			throw new Passkeys_exception('challenge_invalid', $exception->getMessage());
		}

		$credential_id = (string) ($credential['id'] ?? $credential['rawId'] ?? '');

		if ($credential_id === '') {
			throw new Passkeys_exception('credential_malformed', 'the posted credential carries no id');
		}

		$stored = $this->CI->passkey_credential->find_by_credential($credential_id);

		if ($stored === null) {
			throw new Passkeys_exception('credential_unknown', $credential_id);
		}

		if (!empty($row['user_id']) && (int) $row['user_id'] !== (int) $stored['user_id']) {
			throw new Passkeys_exception(
				'credential_of_another_user',
				'challenge for user ' . (int) $row['user_id'] . ', credential of ' . (int) $stored['user_id']
			);
		}

		$record = $this->CI->passkeys_ceremony_lib->verify_assertion($credential, (string) $row['options'], $stored);

		$user = $this->CI->ion_auth->user((int) $stored['user_id'])->row();

		if (!is_object($user) || (int) ($user->active ?? 0) !== 1) {
			throw new Passkeys_exception('user_inactive', 'user ' . (int) $stored['user_id']);
		}

		// A username was typed: the key may only answer for that same account.
		if ($username !== null && !$this->same_identity($user, $username)) {
			throw new Passkeys_exception('credential_of_another_user', 'credential of user ' . (int) $user->id);
		}

		$this->CI->passkey_credential->mark_used($stored['id'], $record->counter);

		log_message('info', 'passkeys: login user_id=' . (int) $user->id . ' credential=' . $credential_id
			. ' counter=' . $record->counter . ' discoverable=' . ($username === null ? 'yes' : 'no'));

		return ['user' => $user, 'credential_id' => $credential_id, 'counter' => $record->counter];
	}

	/**
	 * Leaves the passkey half of a second factor behind for the password half.
	 *
	 * @return array{ticket: string, expires_in: int}
	 */
	public function ticket(object $user): array
	{
		$ttl = $this->CI->passkeys_settings_lib->challenge_ttl();

		return ['ticket' => $this->CI->passkey_challenge->issue_ticket((int) $user->id, $ttl), 'expires_in' => $ttl];
	}

	/**
	 * The password half, with or without a passkey ticket.
	 *
	 * The password is checked by the framework's own login, so attempt counting,
	 * lockout and the active check stay in one place. Without a ticket this is a
	 * plain password sign-in, allowed for whoever owns no passkey.
	 *
	 * @throws Passkeys_exception On any refusal.
	 */
	public function password(string $username, string $password, ?string $ticket, bool $session, ?string $device_uuid = null): array
	{
		$ticket_user = null;

		if (is_string($ticket) && trim($ticket) !== '') {
			try {
				$ticket_user = $this->CI->passkey_challenge->claim_ticket(trim($ticket));
			} catch (RuntimeException $exception) {
				throw new Passkeys_exception('ticket_invalid', $exception->getMessage());
			}
		}

		$this->CI->ion_auth->disable_session();
		$user = $this->CI->ion_auth->login($username, $password);

		if (!is_object($user)) {
			throw new Passkeys_exception('password_invalid', 'login refused for ' . $username);
		}

		if ($ticket_user !== null && (int) $user->id !== (int) $ticket_user) {
			throw new Passkeys_exception('credential_of_another_user', 'ticket for ' . $ticket_user . ', password for ' . (int) $user->id);
		}

		if ($ticket_user === null) {
			$has_passkey = $this->CI->passkey_credential->count_for_user((int) $user->id) > 0;

			if ($this->CI->passkeys_settings_lib->requires_password($has_passkey)) {
				throw new Passkeys_exception('passkey_required', 'user ' . (int) $user->id . ' owns a passkey');
			}
		}

		return $this->complete($user, $session, $device_uuid);
	}

	/**
	 * Opens the session (or issues the API key) for a verified user.
	 *
	 * The user is the same row the password route resolves: same id, same
	 * groups, same `can()`. Nothing is duplicated here.
	 *
	 * @return array<string,mixed>
	 */
	public function complete(object $user, bool $session, ?string $device_uuid = null): array
	{
		$profile = $this->profile($user);

		if ($session) {
			$this->CI->ion_auth->disable_session(false);

			// Fixation protection, as the password route does.
			if (isset($this->CI->session) && $this->CI->session instanceof CI_Session) {
				$this->CI->session->sess_regenerate(false);
			}

			if (!$this->CI->ion_auth_model->set_session($user)) {
				throw new Passkeys_exception('session_failed', 'user ' . (int) $user->id);
			}

			return ['profile' => $profile];
		}

		$this->CI->load->model('Rest_key_model', 'api_key');

		return [
			'profile'     => $profile,
			'api_key'     => $this->CI->api_key->get_user_key($user->id, $device_uuid),
			'device_uuid' => $device_uuid,
		];
	}

	/** The identity a sign-in typed, as the user row holds it. */
	protected function user_id_for(string $identity): ?int
	{
		$id = $this->CI->ion_auth->get_user_id_from_identity(trim($identity));

		return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
	}

	protected function same_identity(object $user, string $identity): bool
	{
		$column = $this->CI->ion_auth->get_identity_column();
		$value  = (string) ($user->{$column} ?? '');

		return $value !== '' && mb_strtolower($value) === mb_strtolower(trim($identity));
	}

	/** @return array<string,mixed> */
	protected function profile(object $user): array
	{
		$profile = clone $user;

		// Same shape the password route answers with, plus the token columns a
		// reset or a remember-me cookie would otherwise hand to a client.
		foreach ([
			'password',
			'active',
			'last_login',
			'activation_code',
			'forgotten_password_code',
			'forgotten_password_time',
			'forgotten_password_selector',
			'remember_code',
		] as $column) {
			unset($profile->{$column});
		}

		return (array) $profile;
	}
}
