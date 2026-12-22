<?php

/**
 * Verifying a stored seal: a token that no longer says what it said is not a
 * seal, and the verdict says why in the reader's language.
 */
final class Timestamp_verifyTest extends TimestampTestCase
{
	public function test_a_token_changed_by_one_byte_does_not_hold_and_is_not_reported_as_holding(): void
	{
		$lib = $this->timestamp_lib();
		$seal = $lib->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());

		$this->timestamp_rewrite_token($seal['id'], $this->token_with_one_changed_byte($seal['id']));

		$verified = $lib->verify(self::$admin_id, $seal['id']);

		$this->assertIsArray($verified);
		$this->assertFalse($verified['verification']['verified']);
		$this->assertSame(Timestamp_verify_result::IMPRINT_MISMATCH, $verified['verification']['reason']);
		$this->assertNotSame($seal['token_sha256'], $verified['token_sha256']);
		$this->assertSame($seal['token_sha256'], $verified['stored_token_sha256']);
	}

	public function test_the_message_says_the_signature_does_not_hold(): void
	{
		$this->language_says('timestamp_verify_imprint_mismatch', 'the signature does not hold');

		$lib = $this->timestamp_lib();
		$seal = $lib->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());
		$this->timestamp_rewrite_token($seal['id'], $this->token_with_one_changed_byte($seal['id']));

		$verified = $lib->verify(self::$admin_id, $seal['id']);

		$this->assertIsArray($verified);
		$this->assertStringContainsString('the signature does not hold', (string) $verified['verification']['message']);
		$this->assertStringContainsString('the token carries', (string) $verified['verification']['detail']);
	}

	public function test_a_truncated_token_is_malformed_and_says_so(): void
	{
		$lib = $this->timestamp_lib();
		$seal = $lib->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());

		$this->timestamp_rewrite_token($seal['id'], substr($this->timestamp_token($seal['id']), 0, 40));

		$verified = $lib->verify(self::$admin_id, $seal['id']);

		$this->assertIsArray($verified);
		$this->assertFalse($verified['verification']['verified']);
		$this->assertSame(Timestamp_verify_result::MALFORMED, $verified['verification']['reason']);
	}

	public function test_a_seal_whose_stored_digest_was_replaced_does_not_hold(): void
	{
		$lib = $this->timestamp_lib();
		$seal = $lib->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());

		$this->db->query('UPDATE timestamp_seal SET digest = ? WHERE id = ?', [hash('sha256', 'something else'), $seal['id']]);

		$verified = $lib->verify(self::$admin_id, $seal['id']);

		$this->assertIsArray($verified);
		$this->assertFalse($verified['verification']['verified']);
		$this->assertSame(Timestamp_verify_result::IMPRINT_MISMATCH, $verified['verification']['reason']);
	}

	public function test_a_seal_that_does_not_exist_is_not_invented(): void
	{
		$this->assertNull($this->timestamp_lib()->verify(self::$admin_id, 987654));
	}

	/** Both shipped languages carry the verdict lines the code asks for. */
	public function test_the_two_shipped_languages_carry_the_verdict_lines(): void
	{
		$spanish = $this->language_file('spanish');
		$english = $this->language_file('english');

		foreach (['timestamp_verify_ok', 'timestamp_verify_malformed', 'timestamp_verify_imprint_mismatch'] as $key) {
			$this->assertArrayHasKey($key, $spanish);
			$this->assertArrayHasKey($key, $english);
		}

		$this->assertStringContainsString('la firma no cuadra', $spanish['timestamp_verify_imprint_mismatch']);
		$this->assertStringContainsString('the signature does not hold', $english['timestamp_verify_imprint_mismatch']);
	}

	/** The stored token with one byte of the imprint it carries flipped. */
	private function token_with_one_changed_byte(int $id): string
	{
		$token = $this->timestamp_token($id);
		$imprint = (string) hex2bin(Timestamp_tsa_fixture::digest());
		$offset = strpos($token, $imprint);

		$this->assertNotFalse($offset, 'the imprint should be inside the stored token');

		$token[$offset] = chr(ord($token[$offset]) ^ 0x01);

		return $token;
	}

	/** @return array<string, string> */
	private function language_file(string $locale): array
	{
		$lang = [];
		require __DIR__ . '/../language/' . $locale . '/timestamp_lang.php';

		return $lang;
	}

	/** Puts one line in the language CI has loaded, so message_for() reads it. */
	private function language_says(string $key, string $line): void
	{
		get_instance()->lang->language[$key] = $line;
	}
}
