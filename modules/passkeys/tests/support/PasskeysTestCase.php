<?php

/**
 * Boots the module inside the consumer project and pins the configuration every
 * case shares: one Relying Party, one origin, a known policy.
 */
abstract class PasskeysTestCase extends AuthTestCase
{
	protected const RP_ID  = 'panel.example.test';

	protected const ORIGIN = 'https://panel.example.test';

	protected const IDENTITY = 'phpunit_passkeys_user';

	protected int $user_id;

	protected Software_authenticator $authenticator;

	protected function setUp(): void
	{
		parent::setUp();

		$this->configure([
			'passkeys_mode'              => 'primary',
			'passkeys_user_verification' => 'required',
			'passkeys_rp_id'             => self::RP_ID,
			'passkeys_origin'            => self::ORIGIN,
			'passkeys_challenge_ttl'     => 120,
			'passkeys_resident_key'      => 'required',
			'passkeys_algorithms'        => [-7, -257, -8],
		]);

		$this->clear_tables();

		$this->user_id = self::create_active_user(self::IDENTITY);

		$this->authenticator = new Software_authenticator(self::RP_ID, self::ORIGIN);
		$this->authenticator->handle = passkeys_b64url_decode(passkeys_user_handle($this->user_id));
	}

	protected function tearDown(): void
	{
		$this->clear_tables();
		self::delete_user_if_exists(self::IDENTITY);
		self::delete_user_if_exists(self::IDENTITY . '_other');

		// password() switches sessions off to stay sessionless; leave ion_auth
		// as the next case expects it.
		get_instance()->ion_auth->disable_session(false);
	}

	/** @param array<string,mixed> $values */
	protected function configure(array $values): void
	{
		$ci = get_instance();

		foreach ($values as $key => $value) {
			$ci->config->set_item($key, $value);
		}

		$ci->load->library(['passkeys/passkeys_settings_lib', 'passkeys/passkeys_ceremony_lib']);
		$ci->passkeys_settings_lib->reset();
		$ci->passkeys_ceremony_lib->reset();
	}

	protected function clear_tables(): void
	{
		$ci = get_instance();
		$ci->load->database();
		$ci->db->query('DELETE FROM passkey_credential WHERE id > 0');
		$ci->db->query('DELETE FROM passkey_challenge WHERE id > 0');
	}

	protected function load_register_lib(): Passkeys_register_lib
	{
		$ci = get_instance();
		$ci->load->library('passkeys/passkeys_register_lib');

		return $ci->passkeys_register_lib;
	}

	protected function load_login_lib(): Passkeys_login_lib
	{
		$ci = get_instance();
		$ci->load->library('passkeys/passkeys_login_lib');

		return $ci->passkeys_login_lib;
	}

	protected function user(int $id = 0): object
	{
		$ci = get_instance();
		$ci->load->library('ion_auth');
		$row = $ci->ion_auth->user($id === 0 ? $this->user_id : $id)->row();

		return is_object($row) ? $row : (object) ['id' => $id];
	}

	/**
	 * A full registration with the given authenticator.
	 *
	 * @return array<string,mixed> The stored credential as the panel lists it.
	 */
	protected function register(?Software_authenticator $authenticator = null, string $name = 'Test key'): array
	{
		$authenticator ??= $this->authenticator;
		$lib = $this->load_register_lib();

		$options   = $lib->options($this->user());
		$credential = $authenticator->attestation((string) $options['publicKey']['challenge']);

		return $lib->register($this->user(), $options['challenge_id'], $credential, $name);
	}

	/**
	 * Options + assertion, without verifying: the negative cases tamper in between.
	 *
	 * @return array{challenge_id: int|string, challenge: string, lib: Passkeys_login_lib}
	 */
	protected function login_options(?string $username = null): array
	{
		$lib    = $this->load_login_lib();
		$result = $lib->options($username);

		return ['challenge_id' => $result['challenge_id'], 'challenge' => (string) $result['publicKey']['challenge'], 'lib' => $lib];
	}

	/** A full sign-in: options, assertion, verification. */
	protected function login(?string $username = null, ?Software_authenticator $authenticator = null): array
	{
		$authenticator ??= $this->authenticator;
		$options = $this->login_options($username);
		$assertion = $authenticator->assertion($options['challenge']);

		return $options['lib']->verify($options['challenge_id'], $assertion, $username);
	}

	protected function credential_rows(): int
	{
		$ci  = get_instance();
		$row = $ci->db->query('SELECT COUNT(*) AS total FROM passkey_credential')->row_array();

		return (int) ($row['total'] ?? 0);
	}
}
