<?php

require_once __DIR__ . '/support/SettingsTestCase.php';

/**
 * What a write leaves behind: one typed row, a refusal when the value does not
 * fit, and an audit row naming who changed what.
 */
final class Settings_writeTest extends SettingsTestCase
{
	public function test_each_type_is_stored_and_read_back_with_its_own_type(): void
	{
		$this->assertTrue($this->settings->set('ixaya.text', 'hello', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));
		$this->assertTrue($this->settings->set('ixaya.number', '42', Settings_schema::TYPE_INT, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));
		$this->assertTrue($this->settings->set('ixaya.flag', true, Settings_schema::TYPE_BOOL, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));
		$this->assertTrue($this->settings->set('ixaya.structure', ['a' => ['b' => 2]], Settings_schema::TYPE_JSON, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));

		$this->assertSame('hello', $this->settings->get('ixaya.text'));
		$this->assertSame(42, $this->settings->get('ixaya.number'));
		$this->assertTrue($this->settings->get('ixaya.flag'));
		$this->assertSame(['a' => ['b' => 2]], $this->settings->get('ixaya.structure'));

		$this->assertSame('42', $this->stored_row('ixaya.number', Settings_schema::SCOPE_GLOBAL, Settings_schema::GLOBAL_SCOPE_KEY)['value']);
		$this->assertSame('1', $this->stored_row('ixaya.flag', Settings_schema::SCOPE_GLOBAL, Settings_schema::GLOBAL_SCOPE_KEY)['value']);
	}

	public function test_a_value_outside_its_type_is_refused(): void
	{
		$this->expectException(Settings_exception::class);
		$this->expectExceptionMessage('settings_error_bad_value');

		$this->settings->set('ixaya.number', 'not-a-number', Settings_schema::TYPE_INT, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR);
	}

	public function test_a_malformed_json_value_is_refused(): void
	{
		$this->expectException(Settings_exception::class);
		$this->expectExceptionMessage('settings_error_bad_value');

		$this->settings->set('ixaya.structure', '{"a":', Settings_schema::TYPE_JSON, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR);
	}

	public function test_an_unknown_type_is_refused(): void
	{
		$this->expectException(Settings_exception::class);
		$this->expectExceptionMessage('settings_error_unknown_type');

		$this->settings->set('ixaya.text', 'x', 'float', Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR);
	}

	public function test_a_stored_key_keeps_its_type(): void
	{
		$this->assertTrue($this->settings->set('ixaya.number', 7, Settings_schema::TYPE_INT, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));

		$this->expectException(Settings_exception::class);
		$this->expectExceptionMessage('settings_error_type_mismatch');

		$this->settings->set('ixaya.number', 'seven', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR);
	}

	public function test_a_write_records_its_actor_and_both_values(): void
	{
		$this->grant_admin();

		$this->assertTrue($this->settings->set('ixaya.text', 'first', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, self::$admin_id));
		$this->assertTrue($this->settings->set('ixaya.text', 'second', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));

		$trail = $this->audit_rows('ixaya.text');

		$this->assertCount(2, $trail);
		$this->assertSame([null, 'first'], array_column($trail, 'old_value'));
		$this->assertSame(['first', 'second'], array_column($trail, 'new_value'));
		$this->assertSame([self::$admin_id, Settings_schema::SYSTEM_ACTOR], array_map('intval', array_column($trail, 'actor_id')));
		$this->assertSame([Settings_schema::SCOPE_GLOBAL, Settings_schema::SCOPE_GLOBAL], array_column($trail, 'scope'));
		$this->assertNotSame('', (string) $trail[0]['changed_at']);
	}

	public function test_deleting_records_who_removed_which_value(): void
	{
		$this->grant_admin();

		$this->assertTrue($this->settings->set('ixaya.text', 'to-delete', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));
		$this->assertTrue($this->settings->forget('ixaya.text', scope: Settings_schema::SCOPE_GLOBAL, actor_id: self::$admin_id));

		$trail = $this->audit_rows('ixaya.text');

		$this->assertCount(2, $trail);
		$this->assertSame('to-delete', $trail[1]['old_value']);
		$this->assertNull($trail[1]['new_value']);
		$this->assertSame(self::$admin_id, (int) $trail[1]['actor_id']);
		$this->assertNull($this->stored_row('ixaya.text', Settings_schema::SCOPE_GLOBAL, Settings_schema::GLOBAL_SCOPE_KEY));
	}

	public function test_deleting_a_key_that_was_not_stored_says_so(): void
	{
		$this->assertFalse($this->settings->forget('ixaya.absent', scope: Settings_schema::SCOPE_GLOBAL, actor_id: Settings_schema::SYSTEM_ACTOR));
	}

	public function test_a_secret_is_encrypted_at_rest_and_masked_in_the_trail(): void
	{
		$this->grant_admin();
		$plain = 'smtp-password-1234';

		$this->assertTrue($this->settings->set('ixaya.smtp.password', $plain, Settings_schema::TYPE_SECRET, Settings_schema::SCOPE_GLOBAL, self::$admin_id));

		$stored = $this->stored_row('ixaya.smtp.password', Settings_schema::SCOPE_GLOBAL, Settings_schema::GLOBAL_SCOPE_KEY);
		$this->assertIsArray($stored);
		$this->assertStringNotContainsString($plain, (string) $stored['value']);
		$this->assertSame($plain, $this->settings->secret('ixaya.smtp.password'));

		$trail = $this->audit_rows('ixaya.smtp.password');
		$this->assertCount(1, $trail);
		$this->assertSame(Settings_schema::AUDIT_MASK, $trail[0]['new_value']);
		$this->assertStringNotContainsString($plain, (string) $trail[0]['new_value'] . (string) $trail[0]['old_value']);
	}

	public function test_a_key_the_project_declares_secret_is_masked_in_the_own_trail_even_as_a_string(): void
	{
		$this->grant_admin();
		$this->config->set_item('settings_secret_keys', ['ixaya.payments.*']);

		$first = 'plain-string-secret-1111';
		$second = 'plain-string-secret-2222';

		$this->assertTrue($this->settings->set('ixaya.payments.stripe.key', $first, Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, self::$admin_id));
		$this->assertTrue($this->settings->set('ixaya.payments.stripe.key', $second, Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, self::$admin_id));

		// The response body already masks it; the trail must not be a second copy of it.
		$presented = $this->settings->present('ixaya.payments.stripe.key', self::$admin_id);
		$this->assertIsArray($presented);
		$this->assertNull($presented['value']);

		$trail = $this->audit_rows('ixaya.payments.stripe.key');
		$this->assertCount(2, $trail);

		// Search the whole serialized trail, not a field by eye: neither write may
		// leave its value anywhere in the rows (including the JSON columns).
		$serialized = json_encode($trail, JSON_THROW_ON_ERROR);
		$this->assertStringNotContainsString($first, $serialized);
		$this->assertStringNotContainsString($second, $serialized);
		$this->assertSame(Settings_schema::AUDIT_MASK, $trail[0]['new_value']);
		$this->assertSame(Settings_schema::AUDIT_MASK, $trail[1]['old_value']);
		$this->assertSame(Settings_schema::AUDIT_MASK, $trail[1]['new_value']);
	}

	public function test_a_tampered_secret_is_a_translatable_refusal(): void
	{
		$this->assertTrue($this->settings->set('ixaya.smtp.password', 'secret-value', Settings_schema::TYPE_SECRET, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));

		$this->db
			->where(['key' => 'ixaya.smtp.password', 'scope' => Settings_schema::SCOPE_GLOBAL])
			->update('settings_value', ['value' => base64_encode('v1' . str_repeat('x', 40))]);

		try {
			$this->settings->secret('ixaya.smtp.password');
			$this->fail('a tampered secret must not decrypt');
		} catch (Settings_exception $exception) {
			$this->assertSame('settings_error_decrypt_failed', $exception->error_key());
			$this->assertSame('The stored secret could not be decrypted with this project\'s key.', $this->settings->line($exception->error_key()));
		}
	}

	public function test_the_same_key_lives_independently_in_each_scope(): void
	{
		$this->assertTrue($this->settings->set('ixaya.text', 'global-value', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));
		$this->assertTrue($this->settings->set('ixaya.text', 'module-value', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_MODULE, Settings_schema::SYSTEM_ACTOR, 'wiki'));
		$this->assertTrue($this->settings->set('ixaya.text', 'user-value', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_USER, self::$member_id));

		$this->assertSame('global-value', $this->stored_row('ixaya.text', Settings_schema::SCOPE_GLOBAL, Settings_schema::GLOBAL_SCOPE_KEY)['value']);
		$this->assertSame('module-value', $this->stored_row('ixaya.text', Settings_schema::SCOPE_MODULE, 'wiki')['value']);
		$this->assertSame('user-value', $this->stored_row('ixaya.text', Settings_schema::SCOPE_USER, (string) self::$member_id)['value']);
	}
}
