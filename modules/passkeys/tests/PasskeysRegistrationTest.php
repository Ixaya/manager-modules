<?php

/**
 * Registering a passkey: the happy path, and every way the answer can be wrong.
 */
class PasskeysRegistrationTest extends PasskeysTestCase
{
	public function test_a_new_key_is_stored_for_the_signed_in_user(): void
	{
		$stored = $this->register(name: 'Laptop Windows Hello');

		$this->assertSame(1, $this->credential_rows());
		$this->assertSame('Laptop Windows Hello', $stored['name']);

		$ci  = get_instance();
		$row = $ci->db->query('SELECT user_id, name FROM passkey_credential')->row_array();

		$this->assertSame($this->user_id, (int) $row['user_id'], 'the key is stored for the same user row');
		$this->assertSame('Laptop Windows Hello', $row['name']);
	}

	public function test_the_same_key_cannot_be_registered_twice(): void
	{
		$this->register();

		$options    = $this->load_register_lib()->options($this->user());
		$credential = $this->authenticator->attestation((string) $options['publicKey']['challenge']);

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('credential_already_registered');

		$this->load_register_lib()->register($this->user(), $options['challenge_id'], $credential, 'Second');
	}

	public function test_an_answer_from_another_origin_is_refused(): void
	{
		$options = $this->load_register_lib()->options($this->user());
		$forged  = $this->authenticator->attestation((string) $options['publicKey']['challenge'], origin: 'https://evil.example.test');

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('origin_mismatch');

		$this->load_register_lib()->register($this->user(), $options['challenge_id'], $forged, 'Forged');
	}

	public function test_an_answer_for_another_relying_party_is_refused(): void
	{
		$options = $this->load_register_lib()->options($this->user());
		$forged  = $this->authenticator->attestation((string) $options['publicKey']['challenge'], rp_id: 'evil.example.test');

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('relying_party_mismatch');

		$this->load_register_lib()->register($this->user(), $options['challenge_id'], $forged, 'Forged');
	}

	public function test_a_challenge_cannot_be_used_twice(): void
	{
		$options    = $this->load_register_lib()->options($this->user());
		$credential = $this->authenticator->attestation((string) $options['publicKey']['challenge']);

		$this->load_register_lib()->register($this->user(), $options['challenge_id'], $credential, 'First');

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('challenge_invalid');

		$this->load_register_lib()->register($this->user(), $options['challenge_id'], $credential, 'Replay');
	}

	public function test_an_expired_challenge_is_refused(): void
	{
		$options    = $this->load_register_lib()->options($this->user());
		$credential = $this->authenticator->attestation((string) $options['publicKey']['challenge']);

		$ci = get_instance();
		$ci->db->query(
			"UPDATE passkey_challenge SET expires_at = now() - interval '1 hour' WHERE id = ?",
			[$options['challenge_id']]
		);

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('challenge_invalid');

		$this->load_register_lib()->register($this->user(), $options['challenge_id'], $credential, 'Late');
	}

	public function test_a_key_that_did_not_verify_the_user_is_refused_when_policy_requires_it(): void
	{
		$options = $this->load_register_lib()->options($this->user());

		// 0x41 = user present + attested data, without user verification.
		$forged = $this->authenticator->attestation((string) $options['publicKey']['challenge'], flags: 0x41);

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('user_verification_required');

		$this->load_register_lib()->register($this->user(), $options['challenge_id'], $forged, 'No UV');
	}

	public function test_the_credential_list_names_what_was_registered(): void
	{
		$this->register(name: 'Phone');
		$this->register(new Software_authenticator(self::RP_ID, self::ORIGIN), name: 'Security key');

		$list = $this->load_register_lib()->list_for($this->user());

		$this->assertCount(2, $list);
		$this->assertSame(['Phone', 'Security key'], array_column($list, 'name'));
	}

	public function test_a_key_can_be_renamed_and_removed(): void
	{
		$stored = $this->register(name: 'Old name');
		$lib    = $this->load_register_lib();

		$lib->rename($this->user(), $stored['id'], 'New name');
		$this->assertSame('New name', $lib->list_for($this->user())[0]['name']);

		$lib->forget($this->user(), $stored['id']);
		$this->assertSame(0, $this->credential_rows());
	}

	public function test_another_users_key_cannot_be_renamed(): void
	{
		$this->register(name: 'Mine');

		$other_id = self::create_active_user(self::IDENTITY . '_other');
		$other    = $this->user($other_id);

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('credential_not_found');

		$this->load_register_lib()->rename($other, 1, 'Stolen');
	}
}
