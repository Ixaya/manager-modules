<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Passkeys_exception.php';
require_once __DIR__ . '/Passkeys_ceremony_lib.php';

/**
 * Registering a passkey for a user who is already signed in.
 *
 * The options are issued by this server and stored; the browser's answer is
 * verified against that stored document, so a client cannot widen the
 * challenge, the origin or the algorithm set it is allowed to use.
 */
class Passkeys_register_lib
{
	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();
		$this->CI->load->library([
			'passkeys/passkeys_settings_lib',
			'passkeys/passkeys_ceremony_lib',
		]);
		$this->CI->load->model([
			'passkeys/passkey_credential',
			'passkeys/passkey_challenge',
		]);
	}

	/**
	 * The creation options, and the id that ties the answer back to them.
	 *
	 * @return array{challenge_id: int|string, publicKey: array<string,mixed>}
	 */
	public function options(object $user): array
	{
		$user_id = (int) $user->id;
		$challenge = random_bytes(Passkeys_ceremony_lib::CHALLENGE_BYTES);

		$options = $this->CI->passkeys_ceremony_lib->creation_options(
			$user_id,
			$this->identity($user),
			$this->display_name($user),
			$this->CI->passkey_credential->ids_for_user($user_id),
			$challenge
		);

		$document = $this->CI->passkeys_ceremony_lib->options_json($options);
		$payload  = json_decode($document, true);

		$this->CI->passkey_challenge->prune();

		$id = $this->CI->passkey_challenge->remember(
			'registration',
			$user_id,
			$challenge,
			is_array($payload) ? $payload : [],
			$this->CI->passkeys_settings_lib->challenge_ttl()
		);

		return ['challenge_id' => $id, 'publicKey' => is_array($payload) ? $payload : []];
	}

	/**
	 * Verifies the answer and stores the credential.
	 *
	 * @param array<string,mixed> $credential The credential the browser posted.
	 *
	 * @return array<string,mixed> The stored credential, as the panel lists it.
	 * @throws Passkeys_exception On any refusal.
	 */
	public function register(object $user, int|string $challenge_id, array $credential, string $name = ''): array
	{
		$user_id = (int) $user->id;

		try {
			$row = $this->CI->passkey_challenge->claim($challenge_id, 'registration', $user_id);
		} catch (RuntimeException $exception) {
			throw new Passkeys_exception('challenge_invalid', $exception->getMessage());
		}

		$stored = $this->CI->passkeys_ceremony_lib->verify_registration(
			$credential,
			(string) $row['options'],
			$user_id
		);

		$stored['name'] = $this->credential_name($name);

		$id = $this->CI->passkey_credential->remember($stored);

		if ($id === false) {
			throw new Passkeys_exception('credential_not_stored', 'insert refused');
		}

		log_message('info', 'passkeys: registered credential ' . $stored['credential_id'] . ' for user ' . $user_id);

		return [
			'id'          => $id,
			'name'        => $stored['name'],
			'transports'  => $stored['transports'],
			'create_date' => $stored['create_date'] ?? date('Y-m-d H:i:s'),
		];
	}

	/** @return list<array<string,mixed>> */
	public function list_for(object $user): array
	{
		return $this->CI->passkey_credential->for_user((int) $user->id);
	}

	public function rename(object $user, int|string $id, string $name): array
	{
		$name = $this->credential_name($name);

		$renamed = $this->CI->passkey_credential->rename($id, (int) $user->id, $name);

		if (!$renamed) {
			throw new Passkeys_exception('credential_not_found', 'id ' . $id);
		}

		return ['id' => $id, 'name' => $name];
	}

	public function forget(object $user, int|string $id): array
	{
		$deleted = $this->CI->passkey_credential->forget($id, (int) $user->id);

		if (!$deleted) {
			throw new Passkeys_exception('credential_not_found', 'id ' . $id);
		}

		return ['id' => $id, 'deleted' => true];
	}

	/** A label the user recognizes in the list; the form may leave it empty. */
	protected function credential_name(string $name): string
	{
		$name = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '');

		if ($name === '') {
			return 'Passkey';
		}

		return mb_substr($name, 0, 100);
	}

	protected function identity(object $user): string
	{
		$column = $this->CI->ion_auth->get_identity_column();
		$value  = $user->{$column} ?? null;

		if (is_string($value) && trim($value) !== '') {
			return trim($value);
		}

		return (string) ($user->username ?? ('user-' . (int) $user->id));
	}

	protected function display_name(object $user): string
	{
		$name = trim(((string) ($user->first_name ?? '')) . ' ' . ((string) ($user->last_name ?? '')));

		return $name === '' ? $this->identity($user) : $name;
	}
}
