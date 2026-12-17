<?php

/**
 * The envelope: what the module writes is not what it stores, and a payload
 * that was touched on its way to the database does not decrypt.
 */
final class Settings_cryptoTest extends CITestCase
{
	public function test_a_secret_round_trips(): void
	{
		$crypto = new Settings_crypto();

		$payload = $crypto->encrypt('smtp-password-1234');

		$this->assertNotSame('smtp-password-1234', $payload);
		$this->assertSame('smtp-password-1234', $crypto->decrypt($payload));
	}

	public function test_two_encryptions_of_the_same_value_differ(): void
	{
		$crypto = new Settings_crypto();

		$this->assertNotSame($crypto->encrypt('same'), $crypto->encrypt('same'));
	}

	public function test_the_payload_is_versioned_and_starts_with_it(): void
	{
		$payload = (new Settings_crypto())->encrypt('value');
		$raw = base64_decode($payload, true);

		$this->assertIsString($raw);
		$this->assertSame('v1', substr($raw, 0, 2));
	}

	public function test_a_tampered_payload_is_refused(): void
	{
		$crypto = new Settings_crypto();
		$raw = base64_decode($crypto->encrypt('value'), true);

		$this->assertIsString($raw);
		$raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 0xFF);

		$this->expectException(Settings_exception::class);
		$this->expectExceptionMessage('settings_error_decrypt_failed');

		$crypto->decrypt(base64_encode($raw));
	}

	public function test_a_payload_from_another_key_is_refused(): void
	{
		$foreign = new Settings_crypto(str_repeat('k', 32));

		$this->expectException(Settings_exception::class);

		(new Settings_crypto(str_repeat('m', 32)))->decrypt($foreign->encrypt('value'));
	}

	public function test_without_material_the_module_refuses_to_encrypt(): void
	{
		$this->expectException(Settings_exception::class);
		$this->expectExceptionMessage('settings_error_no_encryption_key');

		new Settings_crypto('');
	}

	public function test_the_project_key_is_configured_and_used_by_default(): void
	{
		$this->assertTrue(Settings_crypto::is_configured());
		$this->assertSame('round trip', (new Settings_crypto())->decrypt((new Settings_crypto())->encrypt('round trip')));
	}
}
