<?php

/**
 * Reading the trail is its own permission. Being an administrator is not one,
 * and nothing is granted until the project says so.
 */
final class Audit_accessTest extends AuditTestCase
{
	private Audit_lib $audit;

	protected function setUp(): void
	{
		parent::setUp();

		get_instance()->load->library('audit/audit_lib');
		$this->audit = get_instance()->audit_lib;

		Audit_events::record(['action' => 'note.created', 'entity_type' => 'note', 'entity_id' => '1', 'user_id' => self::$member_id]);
	}

	public function test_the_shipped_configuration_grants_nothing_to_an_administrator(): void
	{
		$this->audit_revoke_all();

		$access = $this->audit->access();

		$this->assertFalse($access->can(self::$admin_id, Audit_access::VIEW));
		$this->assertFalse($access->can(self::$admin_id, Audit_access::PURGE));
	}

	public function test_a_caller_without_the_permission_sees_nothing_and_gets_nothing(): void
	{
		$this->audit_revoke_all();

		try {
			$this->audit->search(self::$admin_id, []);
			$this->fail('A caller without audit.view must not read the trail.');
		} catch (Audit_denied_exception $exception) {
			$this->assertStringContainsString(Audit_access::VIEW, $exception->getMessage());
		}

		$this->assertSame(1, $this->audit_count());
	}

	public function test_a_granted_level_may_read(): void
	{
		$this->assertTrue($this->audit->access()->can(self::$admin_id, Audit_access::VIEW));

		$page = $this->audit->search(self::$admin_id, []);

		$this->assertIsArray($page);
		$this->assertSame(1, $page['total']);
	}

	public function test_a_member_is_refused_even_though_an_administrator_may_read(): void
	{
		$this->assertFalse($this->audit->access()->can(self::$member_id, Audit_access::VIEW));

		$this->expectException(Audit_denied_exception::class);

		$this->audit->search(self::$member_id, []);
	}

	public function test_a_group_name_grants_instead_of_a_level(): void
	{
		$this->audit_grant([
			Audit_access::VIEW => ['groups' => ['admin'], 'level' => null],
			Audit_access::PURGE => ['groups' => [], 'level' => null],
		]);

		$this->assertTrue($this->audit->access()->can(self::$admin_id, Audit_access::VIEW));
		$this->assertFalse($this->audit->access()->can(self::$admin_id, Audit_access::PURGE));
	}

	public function test_a_project_resolver_decides_when_it_is_configured(): void
	{
		$this->audit_revoke_all();
		get_instance()->config->set_item('audit_ability_resolver', [Audit_fixture_resolver::class, 'can']);

		Audit_fixture_resolver::$answer = true;
		$this->assertTrue($this->audit->access()->can(self::$member_id, Audit_access::VIEW));
		$this->assertSame(Audit_access::VIEW . ':' . self::$member_id, Audit_fixture_resolver::$asked);

		Audit_fixture_resolver::$answer = false;
		$this->assertFalse($this->audit->access()->can(self::$member_id, Audit_access::VIEW));
	}

	public function test_a_resolver_that_cannot_answer_denies(): void
	{
		get_instance()->config->set_item('audit_ability_resolver', [Audit_fixture_resolver::class, 'can']);

		Audit_fixture_resolver::$answer = null;

		$this->assertFalse($this->audit->access()->can(self::$admin_id, Audit_access::VIEW));
	}

	public function test_purging_needs_its_own_permission(): void
	{
		$this->audit_grant([
			Audit_access::VIEW => ['groups' => [], 'level' => LEVEL_ADMIN],
			Audit_access::PURGE => ['groups' => [], 'level' => null],
		]);
		get_instance()->config->set_item('audit_purge_enabled', true);

		$this->expectException(Audit_denied_exception::class);

		$this->audit->purge(self::$admin_id, '2000-01-01');
	}

	public function test_purging_refuses_while_this_project_has_not_enabled_it(): void
	{
		$this->expectException(RuntimeException::class);

		$this->audit->purge(self::$admin_id, '2000-01-01');
	}

	public function test_an_unidentified_caller_holds_nothing(): void
	{
		$this->assertFalse($this->audit->access()->can(0, Audit_access::VIEW));
		$this->assertNull($this->audit->access()->current_user_id());
	}

	public function test_a_key_authenticated_controller_names_its_own_caller(): void
	{
		$this->assertSame(self::$admin_id, $this->audit->access()->current_user_id(self::$admin_id));
		$this->assertNull($this->audit->access()->current_user_id(0));
	}
}
