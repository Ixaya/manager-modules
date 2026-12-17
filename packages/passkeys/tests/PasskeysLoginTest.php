<?php

/**
 * Signing in with a passkey: the two modes, the discoverable case, and every
 * refusal the card asks for by name.
 */
class PasskeysLoginTest extends PasskeysTestCase
{
	public function test_a_key_signs_in_with_the_username_typed(): void
	{
		$this->register();

		$result = $this->login(self::IDENTITY);

		$this->assertSame($this->user_id, (int) $result['user']->id);
		$this->assertSame(1, (int) $result['counter'], 'the counter of the assertion is stored');
	}

	public function test_a_key_signs_in_without_a_username(): void
	{
		$this->register();

		$result = $this->login();

		$this->assertSame($this->user_id, (int) $result['user']->id, 'the credential identifies the user');
	}

	public function test_the_credential_of_another_user_is_refused(): void
	{
		$this->register();

		// Options narrowed to a different account: this key is not in its list.
		$options = $this->login_options(self::IDENTITY . '_other');

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('credential_of_another_user');

		$options['lib']->verify(
			$options['challenge_id'],
			$this->authenticator->assertion($options['challenge']),
			self::IDENTITY . '_other'
		);
	}

	public function test_a_typed_username_that_is_not_the_keys_owner_is_refused(): void
	{
		$this->register();

		$options = $this->login_options(self::IDENTITY . '_unknown');

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('credential_of_another_user');

		$options['lib']->verify($options['challenge_id'], $this->authenticator->assertion($options['challenge']), self::IDENTITY . '_unknown');
	}

	public function test_a_challenge_cannot_be_used_twice(): void
	{
		$this->register();

		$options   = $this->login_options();
		$assertion = $this->authenticator->assertion($options['challenge']);

		$options['lib']->verify($options['challenge_id'], $assertion);

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('challenge_invalid');

		$options['lib']->verify($options['challenge_id'], $assertion);
	}

	public function test_an_expired_challenge_is_refused(): void
	{
		$this->register();

		$options = $this->login_options();

		$ci = get_instance();
		$ci->db->query(
			"UPDATE passkey_challenge SET expires_at = now() - interval '1 minute' WHERE id = ?",
			[$options['challenge_id']]
		);

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('challenge_invalid');

		$options['lib']->verify($options['challenge_id'], $this->authenticator->assertion($options['challenge']));
	}

	public function test_an_assertion_from_another_origin_is_refused(): void
	{
		$this->register();

		$options = $this->login_options();
		$forged  = $this->authenticator->assertion($options['challenge'], origin: 'https://evil.example.test');

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('origin_mismatch');

		$options['lib']->verify($options['challenge_id'], $forged);
	}

	public function test_an_assertion_for_another_relying_party_is_refused(): void
	{
		$this->register();

		$options = $this->login_options();
		$forged  = $this->authenticator->assertion($options['challenge'], rp_id: 'evil.example.test');

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('relying_party_mismatch');

		$options['lib']->verify($options['challenge_id'], $forged);
	}

	public function test_a_counter_that_does_not_grow_is_refused_and_the_key_is_flagged(): void
	{
		$this->register();

		$this->login(null); // counter 1
		$this->login(null); // counter 2

		$options = $this->login_options();
		$clone   = $this->authenticator->assertion($options['challenge'], count: 1);

		try {
			$options['lib']->verify($options['challenge_id'], $clone);
			$this->fail('a counter that went backwards must be refused');
		} catch (Passkeys_exception $exception) {
			$this->assertStringContainsString('cloned_credential', $exception->getMessage());
		}

		$ci  = get_instance();
		$row = $ci->db->query('SELECT cloned_at FROM passkey_credential')->row_array();

		$this->assertNotNull($row['cloned_at'], 'the credential is flagged for an operator to see');
	}

	public function test_a_key_holder_receives_an_api_key_in_primary_mode(): void
	{
		$this->register();

		$verified = $this->login();

		$completed = $this->load_login_lib()->complete($verified['user'], false, '6f1f8f0e-3a4b-4c9d-9a5e-1f2b3c4d5e6f');

		$this->assertArrayHasKey('api_key', $completed);
		$this->assertNotEmpty($completed['api_key'], 'the key path opens the same door the password path does');
		$this->assertSame($this->user_id, (int) $completed['profile']['id']);
	}

	public function test_second_factor_keeps_the_session_closed_until_the_password_arrives(): void
	{
		$this->configure(['passkeys_mode' => 'second_factor']);
		$this->register();

		$verified = $this->login();

		$settings = get_instance()->passkeys_settings_lib;
		$this->assertTrue($settings->requires_password(true), 'a key holder still needs the password');

		$ticket = $this->load_login_lib()->ticket($verified['user']);

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('passkey_required');

		// The password alone does not open it either: same account, no ticket.
		$this->load_login_lib()->password(self::IDENTITY, self::PASSWORD, null, false);
	}

	public function test_the_password_completes_a_verified_key(): void
	{
		$this->configure(['passkeys_mode' => 'second_factor']);
		$this->register();

		$verified = $this->login();
		$ticket   = $this->load_login_lib()->ticket($verified['user']);

		$completed = $this->load_login_lib()->password(self::IDENTITY, self::PASSWORD, $ticket['ticket'], false);

		$this->assertArrayHasKey('api_key', $completed);
		$this->assertSame($this->user_id, (int) $completed['profile']['id']);
	}

	public function test_a_second_factor_ticket_is_single_use(): void
	{
		$this->configure(['passkeys_mode' => 'second_factor']);
		$this->register();

		$verified = $this->login();
		$ticket   = $this->load_login_lib()->ticket($verified['user']);

		$this->load_login_lib()->password(self::IDENTITY, self::PASSWORD, $ticket['ticket'], false);

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('ticket_invalid');

		$this->load_login_lib()->password(self::IDENTITY, self::PASSWORD, $ticket['ticket'], false);
	}

	public function test_a_user_without_a_key_signs_in_with_the_password(): void
	{
		$this->configure(['passkeys_mode' => 'second_factor']);

		$completed = $this->load_login_lib()->password(self::IDENTITY, self::PASSWORD, null, false);

		$this->assertSame($this->user_id, (int) $completed['profile']['id'], 'nothing changed for whoever owns no key');
		$this->assertArrayHasKey('api_key', $completed);
	}

	public function test_a_key_holder_still_signs_in_with_the_password_once_the_check_is_primary(): void
	{
		$this->configure(['passkeys_mode' => 'primary']);
		$this->register();

		$completed = $this->load_login_lib()->password(self::IDENTITY, self::PASSWORD, null, false);

		$this->assertSame($this->user_id, (int) $completed['profile']['id']);
	}

	public function test_a_wrong_password_is_refused(): void
	{
		$this->register();

		$this->expectException(Passkeys_exception::class);
		$this->expectExceptionMessage('password_invalid');

		$this->load_login_lib()->password(self::IDENTITY, 'WrongPassword!', null, false);
	}
}
