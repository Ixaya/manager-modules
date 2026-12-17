<?php

/**
 * Fixture base for the module's suite: a member and a group admin, an empty
 * settings_value/settings_audit, and the library loaded from the booted project.
 */
abstract class SettingsTestCase extends AuthTestCase
{
	protected const MEMBER_IDENTITY = 'settings-member@example.com';

	protected const ADMIN_IDENTITY = 'settings-admin@example.com';

	protected static int $member_id;

	protected static int $admin_id;

	protected Settings_lib $settings;

	private bool $admin_granted = false;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		self::$member_id = self::create_active_user(self::MEMBER_IDENTITY);
		self::$admin_id = self::create_active_user(self::ADMIN_IDENTITY);

		self::clear_settings();
	}

	public static function tearDownAfterClass(): void
	{
		self::clear_settings();
	}

	protected function setUp(): void
	{
		parent::setUp();

		self::clear_settings();

		// The audit seam is proven on its own; every other case reads this module's own
		// table, so the assertions do not depend on whether the audit package is installed.
		$this->config->set_item('settings_audit_target', 'own');

		$ci = get_instance();
		$ci->load->library('settings/settings_lib');
		$this->settings = $ci->settings_lib;
	}

	protected function tearDown(): void
	{
		$this->revoke_admin();

		$this->config->set_item('settings_file_values', []);
		$this->config->set_item('settings_secret_keys', []);
		$this->config->set_item('settings_permissions', [
			'read' => '',
			'write_own' => '',
			'write_module' => '',
			'write_global' => '',
		]);
		$this->config->set_item('settings_permission_checker', null);
		$this->config->set_item('settings_read_level', 0);
		$this->config->set_item('settings_audit_target', 'auto');
		putenv('SETTINGS_IXAYA_TEST_KEY');
		putenv('SETTINGS_IXAYA_TEST_NUMBER');
		putenv('SETTINGS_IXAYA_TEST_FLAG');
		putenv('SETTINGS_IXAYA_TEST_SECRET');

		parent::tearDown();
	}

	protected static function clear_settings(): void
	{
		$db = get_instance()->db;

		// The framework's guard refuses a DELETE with no WHERE: id > 0 is the guard's shape.
		$db->where('id >', 0)->delete('settings_value');
		$db->where('id >', 0)->delete('settings_audit');
	}

	/** Adds the admin fixture to the framework's admin group, once per test. */
	protected function grant_admin(): void
	{
		if ($this->admin_granted) {
			return;
		}

		self::$auth->add_to_group((int) GROUP_ADMIN_ID, self::$admin_id);
		$this->admin_granted = true;
	}

	protected function revoke_admin(): void
	{
		if (!$this->admin_granted) {
			return;
		}

		self::$auth->remove_from_group((int) GROUP_ADMIN_ID, self::$admin_id);
		$this->admin_granted = false;
	}

	/** @return array<string, mixed>|null */
	protected function stored_row(string $key, string $scope, string $owner): ?array
	{
		return $this->db
			->where(['key' => $key, 'scope' => $scope, 'scope_key' => $owner])
			->get('settings_value')
			->row_array();
	}

	/** @return list<array<string, mixed>> */
	protected function audit_rows(string $key): array
	{
		return $this->db
			->where('key', $key)
			->order_by('id', 'ASC')
			->get('settings_audit')
			->result_array();
	}
}
