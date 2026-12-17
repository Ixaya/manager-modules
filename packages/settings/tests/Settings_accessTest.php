<?php

require_once __DIR__ . '/support/SettingsTestCase.php';

/**
 * Who may write what: a member writes their own values and nothing else, an
 * admin writes the global ones, and the project's own permission checker wins
 * over the group level when it is installed.
 */
final class Settings_accessTest extends SettingsTestCase
{
	public function test_a_member_writes_their_own_value(): void
	{
		$this->assertTrue($this->settings->can_write(self::$member_id, Settings_schema::SCOPE_USER));
		$this->assertTrue($this->settings->set('ixaya.text', 'mine', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_USER, self::$member_id));
		$this->assertSame('mine', $this->settings->get('ixaya.text', user_id: self::$member_id));
	}

	public function test_a_member_without_the_permission_cannot_write_global(): void
	{
		$this->assertFalse($this->settings->can_write(self::$member_id, Settings_schema::SCOPE_GLOBAL));

		try {
			$this->settings->set('ixaya.text', 'not-mine', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, self::$member_id);
			$this->fail('a member must not write a global value');
		} catch (Settings_exception $exception) {
			$this->assertSame('settings_error_not_allowed', $exception->error_key());
		}

		$this->assertNull($this->stored_row('ixaya.text', Settings_schema::SCOPE_GLOBAL, Settings_schema::GLOBAL_SCOPE_KEY));
		$this->assertSame([], $this->audit_rows('ixaya.text'));
	}

	public function test_a_member_without_the_permission_cannot_write_a_module_value(): void
	{
		$this->expectException(Settings_exception::class);

		$this->settings->set('ixaya.text', 'module', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_MODULE, self::$member_id, 'wiki');
	}

	public function test_an_admin_writes_global_and_module_values(): void
	{
		$this->grant_admin();

		$this->assertTrue($this->settings->set('ixaya.text', 'global', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, self::$admin_id));
		$this->assertTrue($this->settings->set('ixaya.text', 'module', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_MODULE, self::$admin_id, 'wiki'));

		$this->assertSame('global', $this->settings->get('ixaya.text', user_id: self::$member_id));
	}

	public function test_server_side_code_writes_any_scope(): void
	{
		$this->assertTrue($this->settings->can_write(Settings_schema::SYSTEM_ACTOR, Settings_schema::SCOPE_GLOBAL));
		$this->assertTrue($this->settings->set('ixaya.text', 'from-a-cron', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));
		$this->assertSame(Settings_schema::SYSTEM_ACTOR, (int) $this->audit_rows('ixaya.text')[0]['actor_id']);
	}

	public function test_the_project_permission_checker_wins_over_the_group_level(): void
	{
		$this->config->set_item('settings_permissions', [
			'read' => '',
			'write_own' => '',
			'write_module' => '',
			'write_global' => 'settings.manage',
		]);

		$this->config->set_item('settings_permission_checker', static function (int $user_id, string $permission): bool {
			return $user_id === self::$member_id && $permission === 'settings.manage';
		});

		$this->assertTrue($this->settings->set('ixaya.text', 'granted-by-rbac', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, self::$member_id), 'the checker grants the permission to the member');

		$this->grant_admin();
		try {
			$this->settings->set('ixaya.other', 'refused-by-rbac', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, self::$admin_id);
			$this->fail('the checker denies the permission to the admin, whatever its level');
		} catch (Settings_exception $exception) {
			$this->assertSame('settings_error_not_allowed', $exception->error_key());
		}
	}

	public function test_a_named_permission_without_a_checker_falls_back_to_the_level(): void
	{
		$this->config->set_item('settings_permissions', [
			'read' => '',
			'write_own' => '',
			'write_module' => '',
			'write_global' => 'settings.manage',
		]);

		$this->grant_admin();

		$this->assertTrue($this->settings->set('ixaya.text', 'admin-anyway', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, self::$admin_id));
	}

	public function test_the_read_level_closes_the_listing(): void
	{
		$this->assertTrue($this->settings->can_read(self::$member_id));

		$this->config->set_item('settings_read_level', 10);

		$this->assertFalse($this->settings->can_read(self::$member_id));

		$this->expectException(Settings_exception::class);

		$this->settings->list_values(self::$member_id);
	}

	public function test_an_admin_lists_global_module_and_own_values_but_not_another_users(): void
	{
		$this->grant_admin();
		$this->settings->set('ixaya.global', 'g', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, self::$admin_id);
		$this->settings->set('ixaya.module', 'm', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_MODULE, self::$admin_id, 'wiki');
		$this->settings->set('ixaya.own', 'o', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_USER, self::$admin_id);
		$this->settings->set('ixaya.member', 'x', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_USER, self::$member_id);

		$listed = $this->settings->list_values(self::$admin_id, 'wiki');
		$this->assertIsArray($listed);

		$keys = array_column($listed, 'key');
		sort($keys);

		$this->assertSame(['ixaya.global', 'ixaya.module', 'ixaya.own'], $keys);
	}
}
