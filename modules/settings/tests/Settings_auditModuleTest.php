<?php

require_once __DIR__ . '/support/SettingsTestCase.php';

/**
 * The audit seam: ixaya/manager-module-audit records the change when the project
 * installed it, and this module's own table does when it did not (or when the
 * project says so). Skipped, not failed, in a project without the audit package.
 */
final class Settings_auditModuleTest extends SettingsTestCase
{
	private const KEY = 'ixaya.audited';

	protected function setUp(): void
	{
		parent::setUp();

		$this->config->set_item('settings_audit_target', 'auto');
	}

	protected function tearDown(): void
	{
		self::clear_audit_events();

		parent::tearDown();
	}

	public function test_the_audit_module_records_the_change_when_it_is_installed(): void
	{
		$this->require_audit_module();
		self::clear_audit_events();

		$this->assertTrue($this->settings->set(self::KEY, 'value', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));

		$events = $this->events_for('global/' . self::KEY);

		$this->assertCount(1, $events);
		$this->assertSame('settings.changed', $events[0]['action']);
		$this->assertSame('setting', $events[0]['entity_type']);
		$this->assertSame('system', $events[0]['auth_method']);
		$this->assertSame([], $this->audit_rows(self::KEY), 'the own table must stay empty while the audit module records');
	}

	public function test_a_secret_reaches_the_audit_module_masked(): void
	{
		$this->require_audit_module();
		self::clear_audit_events();

		$plain = 'audit-module-secret-1234';
		$this->assertTrue($this->settings->set(self::KEY, $plain, Settings_schema::TYPE_SECRET, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));

		$events = $this->events_for('global/' . self::KEY);

		$this->assertCount(1, $events);
		$this->assertStringNotContainsString($plain, (string) $events[0]['data_before'] . (string) $events[0]['data_after']);
		$this->assertStringContainsString(Settings_schema::AUDIT_MASK, (string) $events[0]['data_after']);
	}

	public function test_a_key_declared_secret_reaches_the_audit_module_masked_as_a_string_too(): void
	{
		$this->require_audit_module();
		self::clear_audit_events();
		$this->config->set_item('settings_secret_keys', ['ixaya.payments.*']);

		$first = 'module-plain-secret-1111';
		$second = 'module-plain-secret-2222';

		$this->assertTrue($this->settings->set('ixaya.payments.key', $first, Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));
		$this->assertTrue($this->settings->set('ixaya.payments.key', $second, Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));

		$events = $this->events_for('global/ixaya.payments.key');

		$this->assertCount(2, $events);
		$serialized = json_encode($events, JSON_THROW_ON_ERROR);
		$this->assertStringNotContainsString($first, $serialized);
		$this->assertStringNotContainsString($second, $serialized);
		$this->assertStringContainsString(Settings_schema::AUDIT_MASK, (string) $events[0]['data_after']);
		$this->assertStringContainsString(Settings_schema::AUDIT_MASK, (string) $events[1]['data_before']);
		$this->assertSame([], $this->audit_rows('ixaya.payments.key'), 'the own table must stay empty while the audit module records');
	}

	public function test_the_own_table_is_used_when_the_project_forces_it(): void
	{
		$this->require_audit_module();
		self::clear_audit_events();

		$this->config->set_item('settings_audit_target', 'own');

		$this->assertTrue($this->settings->set(self::KEY, 'value', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));

		$this->assertCount(1, $this->audit_rows(self::KEY), 'settings_audit records the change');
		$this->assertSame([], $this->events_for('global/' . self::KEY), 'the audit module must not be written to');
	}

	public function test_without_the_audit_package_the_own_table_records(): void
	{
		if ($this->db->table_exists('audit_event')) {
			$this->markTestSkipped('ixaya/manager-module-audit is installed here; the fallback is proven by the other cases of this class and by the suite run on the clone without it.');
		}

		$this->assertTrue($this->settings->set(self::KEY, 'value', Settings_schema::TYPE_STRING, Settings_schema::SCOPE_GLOBAL, Settings_schema::SYSTEM_ACTOR));

		$this->assertCount(1, $this->audit_rows(self::KEY));
	}

	/** @return list<array<string, mixed>> */
	private function events_for(string $entity_id): array
	{
		return $this->db
			->where('entity_id', $entity_id)
			->order_by('id', 'ASC')
			->get('audit_event')
			->result_array();
	}

	private function require_audit_module(): void
	{
		if (!$this->db->table_exists('audit_event')) {
			$this->markTestSkipped('ixaya/manager-module-audit is not installed in this project.');
		}
	}

	/** Guarded cleanup: a skip in setUp must not delete from a table that is not there. */
	private static function clear_audit_events(): void
	{
		$db = get_instance()->db;

		if (!$db->table_exists('audit_event')) {
			return;
		}

		$db->where('id >', 0)->delete('audit_event');
	}
}
