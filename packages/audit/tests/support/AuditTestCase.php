<?php

/**
 * Shared fixture: two real users at the two group levels the scaffold ships,
 * an empty history, and the grant a project would configure.
 *
 * The permission is written the way a project writes it — through the module's
 * own rule — so the suite never proves access by being an administrator.
 */
abstract class AuditTestCase extends CITestCase
{
	protected const MEMBER_IDENTITY = 'audit-member@example.com';
	protected const ADMIN_IDENTITY  = 'audit-admin@example.com';
	protected const PASSWORD        = 'Audit123!';

	protected static int $member_id = 0;
	protected static int $admin_id = 0;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		self::$member_id = self::audit_make_user(self::MEMBER_IDENTITY, (int) GROUP_MEMBER_ID);
		self::$admin_id = self::audit_make_user(self::ADMIN_IDENTITY, (int) GROUP_ADMIN_ID);
	}

	protected function setUp(): void
	{
		parent::setUp();

		$this->audit_clear();

		// The fixture project's own config/audit.php is a policy; every case
		// here states the one it exercises instead of inheriting it.
		$config = get_instance()->config;
		$config->set_item('audit_strict', false);
		$config->set_item('audit_chain', true);
		$config->set_item('audit_purge_enabled', false);
		$config->set_item('audit_ability_resolver', null);

		$this->audit_grant();
	}

	protected function tearDown(): void
	{
		$this->audit_clear();

		$config = get_instance()->config;
		$config->set_item('audit_strict', false);
		$config->set_item('audit_chain', true);
		$config->set_item('audit_purge_enabled', false);
		$config->set_item('audit_ability_resolver', null);

		parent::tearDown();
	}

	/** Empties the module's own table between tests; this is a fixture, not a purge. */
	protected function audit_clear(): void
	{
		$this->db->query('DELETE FROM audit_event WHERE id > 0');
	}

	/**
	 * Grants both abilities to the admin level, the way a project configures it.
	 *
	 * @param array<string, array{groups: array<int, string>, level: ?int}> $abilities Overrides merged over the default grant.
	 */
	protected function audit_grant(array $abilities = []): void
	{
		get_instance()->load->config('audit', false, true);

		get_instance()->config->set_item('audit_abilities', $abilities + [
			Audit_access::VIEW => ['groups' => [], 'level' => LEVEL_ADMIN],
			Audit_access::PURGE => ['groups' => [], 'level' => LEVEL_ADMIN],
		]);
	}

	/** The shipped configuration: neither ability is granted to anybody. */
	protected function audit_revoke_all(): void
	{
		get_instance()->load->config('audit', false, true);

		get_instance()->config->set_item('audit_abilities', [
			Audit_access::VIEW => ['groups' => [], 'level' => null],
			Audit_access::PURGE => ['groups' => [], 'level' => null],
		]);
	}

	/** One stored row, as the database has it. */
	protected function audit_row(int|string|null $id): array
	{
		if ($id === null) {
			return [];
		}

		$row = $this->db->where('id', $id)->get('audit_event')->row_array();

		return is_array($row) ? $row : [];
	}

	/** How many entries the table holds. */
	protected function audit_count(): int
	{
		return (int) $this->db->count_all_results('audit_event');
	}

	/** Creates (or recreates) one active user in $group_id and returns its id. */
	protected static function audit_make_user(string $identity, int $group_id): int
	{
		get_instance()->load->model('ion_auth_model');

		$existing = get_instance()->ion_auth_model->get_user_id_from_identity($identity);
		if ($existing !== false && $existing !== null) {
			get_instance()->ion_auth_model->delete_user((int) $existing);
		}

		$user_id = get_instance()->ion_auth_model->register(
			$identity,
			self::PASSWORD,
			$identity,
			['first_name' => 'Audit', 'last_name' => 'Fixture'],
		);

		if ($user_id === false) {
			throw new RuntimeException("audit fixture: could not create {$identity}.");
		}

		get_instance()->ion_auth_model->activate((int) $user_id);
		get_instance()->ion_auth_model->add_to_group($group_id, (int) $user_id);

		return (int) $user_id;
	}
}
