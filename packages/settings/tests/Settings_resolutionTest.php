<?php

require_once __DIR__ . '/support/SettingsTestCase.php';

/**
 * The precedence the module promises: user > module > global > file >
 * environment, measured with all five layers planted at once and then removed
 * one by one.
 */
final class Settings_resolutionTest extends SettingsTestCase
{
	private const KEY = 'ixaya.test.key';

	public function test_all_five_layers_planted_at_once_let_the_user_win(): void
	{
		$this->plant_all_five_layers();

		$this->assertSame('from-user', $this->settings->get(self::KEY, user_id: self::$member_id, module: 'wiki'));

		$trace = $this->settings->explain(self::KEY, self::$member_id, 'wiki');

		$this->assertSame('user', $trace['winner']);
		$this->assertSame(['user', 'module', 'global', 'file', 'environment'], array_column($trace['layers'], 'layer'));
		$this->assertSame([true, true, true, true, true], array_column($trace['layers'], 'defined'));
		$this->assertSame(['from-user', 'from-module', 'from-global', 'from-file', 'from-environment'], array_column($trace['layers'], 'value'));
	}

	public function test_removing_layers_one_by_one_hands_the_key_down_the_chain(): void
	{
		$this->plant_all_five_layers();

		$resolution = function (): string {
			$value = $this->settings->get(self::KEY, user_id: self::$member_id, module: 'wiki');
			$this->assertIsString($value);

			return $value;
		};

		$this->assertSame('from-user', $resolution(), 'the user layer wins');

		$this->assertTrue($this->settings->forget(self::KEY, scope: Settings_schema::SCOPE_USER, actor_id: self::$member_id));
		$this->assertSame('from-module', $resolution(), 'without a user row the module layer wins');

		$this->assertTrue($this->settings->forget(self::KEY, scope: Settings_schema::SCOPE_MODULE, actor_id: Settings_schema::SYSTEM_ACTOR, module: 'wiki'));
		$this->assertSame('from-global', $resolution(), 'without a module row the global row wins');

		$this->assertTrue($this->settings->forget(self::KEY, scope: Settings_schema::SCOPE_GLOBAL, actor_id: Settings_schema::SYSTEM_ACTOR));
		$this->assertSame('from-file', $resolution(), 'without a global row the project file wins');

		$this->config->set_item('settings_file_values', []);
		$this->assertSame('from-environment', $resolution(), 'without a file value the environment wins');

		putenv('SETTINGS_IXAYA_TEST_KEY');
		$this->assertNull($this->settings->get(self::KEY, user_id: self::$member_id, module: 'wiki'), 'with no layer at all the key is undefined');
		$this->assertFalse($this->settings->is_defined(self::KEY, self::$member_id, 'wiki'));
		$this->assertSame('fallback', $this->settings->get(self::KEY, 'fallback', self::$member_id, 'wiki'));
	}

	public function test_a_module_row_does_not_answer_for_another_module(): void
	{
		$this->assertTrue($this->settings->set(self::KEY, 'wiki-only', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_MODULE, Settings_schema::SYSTEM_ACTOR, 'wiki'));

		$this->assertSame('wiki-only', $this->settings->get(self::KEY, user_id: self::$member_id, module: 'wiki'));
		$this->assertNull($this->settings->get(self::KEY, user_id: self::$member_id, module: 'blog'));
	}

	public function test_a_user_row_only_answers_for_that_user(): void
	{
		$this->assertTrue($this->settings->set(self::KEY, 'member-only', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_USER, self::$member_id));

		$this->assertSame('member-only', $this->settings->get(self::KEY, user_id: self::$member_id));
		$this->assertNull($this->settings->get(self::KEY, user_id: self::$admin_id));
	}

	public function test_the_typed_getters_coerce_the_layer_that_won(): void
	{
		putenv('SETTINGS_IXAYA_TEST_NUMBER=7');
		putenv('SETTINGS_IXAYA_TEST_FLAG=true');

		$this->assertSame(7, $this->settings->int('ixaya.test.number'));
		$this->assertTrue($this->settings->bool('ixaya.test.flag'));
		$this->assertSame(3, $this->settings->int('ixaya.test.missing', 3));
		$this->assertFalse($this->settings->bool('ixaya.test.missing', false));

		$this->assertTrue($this->settings->set(self::KEY, 42, Settings_schema::TYPE_INT, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));
		$this->assertSame(42, $this->settings->int(self::KEY));
		$this->assertSame(42, $this->settings->get(self::KEY));

		$this->assertTrue($this->settings->set('ixaya.test.flag', ['rows' => 25], Settings_schema::TYPE_JSON, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));
		$this->assertSame(['rows' => 25], $this->settings->json('ixaya.test.flag'));
	}

	/** Plants one value per layer, all for the same key. */
	private function plant_all_five_layers(): void
	{
		putenv('SETTINGS_IXAYA_TEST_KEY=from-environment');
		$this->config->set_item('settings_file_values', [self::KEY => 'from-file']);

		$this->assertTrue($this->settings->set(self::KEY, 'from-global', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));
		$this->assertTrue($this->settings->set(self::KEY, 'from-module', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_MODULE, Settings_schema::SYSTEM_ACTOR, 'wiki'));
		$this->assertTrue($this->settings->set(self::KEY, 'from-user', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_USER, self::$member_id));
	}
}
