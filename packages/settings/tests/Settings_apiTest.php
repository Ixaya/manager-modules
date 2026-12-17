<?php

require_once __DIR__ . '/support/SettingsTestCase.php';

/**
 * What a response body may carry. Each body is serialized and searched for the
 * value itself, and for its base64 form: a secret that shows up in any of them
 * is a leak whether or not a human would notice it on screen.
 */
final class Settings_apiTest extends SettingsTestCase
{
	private const PLAIN = 'smtp-password-1234';

	private const ENV_PLAIN = 'env-only-secret-5678';

	public function test_no_response_body_carries_a_stored_secret_in_clear(): void
	{
		$this->assertTrue($this->settings->set('ixaya.smtp.password', self::PLAIN, Settings_schema::TYPE_SECRET, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));
		$this->assertTrue($this->settings->set('ixaya.text', 'visible-value', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));

		$bodies = $this->bodies_for('ixaya.smtp.password');

		foreach ($bodies as $name => $body) {
			$json = json_encode($body);

			$this->assertIsString($json);
			$this->assertStringNotContainsString(self::PLAIN, $json, "the {$name} body must not carry the secret");
			$this->assertStringNotContainsString(base64_encode(self::PLAIN), $json, "the {$name} body must not carry it encoded either");
		}

		$this->assertTrue($bodies['show']['response']['defined']);
		$this->assertNull($bodies['show']['response']['value']);
		$this->assertSame('secret', $bodies['show']['response']['type']);

		$secret_row = $this->row_named($bodies['list']['response']['values'], 'ixaya.smtp.password');
		$this->assertTrue($secret_row['defined']);
		$this->assertNull($secret_row['value']);

		$this->assertSame('visible-value', $this->row_named($bodies['list']['response']['values'], 'ixaya.text')['value']);
	}

	public function test_a_secret_that_only_the_environment_defines_is_masked_too(): void
	{
		putenv('SETTINGS_IXAYA_TEST_SECRET=' . self::ENV_PLAIN);
		$this->config->set_item('settings_secret_keys', ['ixaya.test.secret']);

		$bodies = $this->bodies_for('ixaya.test.secret');

		foreach ($bodies as $name => $body) {
			$json = json_encode($body);

			$this->assertIsString($json);
			$this->assertStringNotContainsString(self::ENV_PLAIN, $json, "the {$name} body must not carry the environment secret");
		}

		$this->assertTrue($bodies['show']['response']['defined']);
		$this->assertSame('environment', $bodies['show']['response']['source']);
	}

	public function test_the_environment_secret_is_still_readable_from_code(): void
	{
		putenv('SETTINGS_IXAYA_TEST_SECRET=' . self::ENV_PLAIN);
		$this->config->set_item('settings_secret_keys', ['ixaya.test.secret']);

		$this->assertSame(self::ENV_PLAIN, $this->settings->secret('ixaya.test.secret'));
	}

	public function test_the_audit_trail_is_not_part_of_a_response_and_carries_no_secret(): void
	{
		$this->assertTrue($this->settings->set('ixaya.smtp.password', self::PLAIN, Settings_schema::TYPE_SECRET, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));

		$trail = json_encode($this->audit_rows('ixaya.smtp.password'));

		$this->assertIsString($trail);
		$this->assertStringNotContainsString(self::PLAIN, $trail);
	}

	/**
	 * The four bodies the API builds for one key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function bodies_for(string $key): array
	{
		$values = $this->settings->list_values(self::$admin_id);

		return [
			'list' => ['status' => 1, 'response' => ['values' => $values, 'total' => is_array($values) ? count($values) : 0]],
			'show' => ['status' => 1, 'response' => $this->settings->present($key, self::$admin_id)],
			'explain' => ['status' => 1, 'response' => $this->settings->explain($key, self::$admin_id)],
		];
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 * @return array<string, mixed>
	 */
	private function row_named(array $rows, string $key): array
	{
		foreach ($rows as $row) {
			if (($row['key'] ?? null) === $key) {
				return $row;
			}
		}

		$this->fail("the list body does not name '{$key}'");
	}
}
