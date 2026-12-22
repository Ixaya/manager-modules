<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once APPPATH . 'modules/rbac/libraries/Rbac_auth_provider.php';

/**
 * The rbac resolver: what a slug in the permission catalogue answers (a per-user
 * exception first, deny over allow, then a grant on any of the user's groups),
 * what a slug outside it answers (abstain, so the seam falls back to the legacy
 * gate), and that the seam puts both halves together.
 */
class Rbac_auth_providerTest extends CITestCase
{
	private const SLUG_MANAGED   = 'phpunit.rbac.managed';
	private const SLUG_UNMANAGED = 'phpunit.rbac.unmanaged';
	private const ROLE_GROUP     = 'phpunit_rbac_role';
	private const IDENTITY       = 'phpunit_rbac_user';

	private int $user_id;
	private int $permission_id;
	private Rbac_auth_provider $provider;

	protected function setUp(): void
	{
		$this->load->database();

		if (!$this->db->table_exists('permission')) {
			$this->markTestSkipped('The rbac tables do not exist in this database: run the module migrations first.');
		}

		$this->load->model('rest_user_group');

		$this->clean_up();
		$this->seed_group_and_user();

		$this->provider = new Rbac_auth_provider();
	}

	protected function tearDown(): void
	{
		$this->clean_up();
	}

	/** Removes this class's fixtures in FK order: pivots before their parents. */
	private function clean_up(): void
	{
		$this->db->where('slug', self::SLUG_MANAGED)->delete('permission');
		$this->db->where('slug', self::SLUG_UNMANAGED)->delete('permission');

		$user = $this->db->select('id')->where('username', self::IDENTITY)->get('user')->row();
		if (isset($user->id)) {
			$this->db->where('user_id', (int) $user->id)->delete('user_group');
			$this->db->where('id', (int) $user->id)->delete('user');
		}

		$group = $this->db->select('id')->where('name', self::ROLE_GROUP)->get('group')->row();
		if (isset($group->id)) {
			$this->db->where('group_id', (int) $group->id)->delete('user_group');
			$this->db->where('id', (int) $group->id)->delete('group');
		}
	}

	private function seed_group_and_user(): void
	{
		$this->db->insert('group', ['name' => self::ROLE_GROUP, 'description' => 'PHPUnit fixture role', 'level' => 7]);
		$group_id = (int) $this->db->insert_id();

		$this->db->insert('user', [
			'ip_address' => '127.0.0.1',
			'username'   => self::IDENTITY,
			'email'      => self::IDENTITY . '@example.test',
			'password'   => '$2y$11$ccccccccccccccccccccccccccccccccccccccccccccccccccccc',
			'created_on' => 1797000000,
			'active'     => 1,
			'first_name' => 'PHPUnit',
			'last_name'  => 'Rbac',
		]);
		$this->user_id = (int) $this->db->insert_id();

		$this->assertGreaterThan(0, $group_id, 'fixture group not inserted');
		$this->assertGreaterThan(0, $this->user_id, 'fixture user not inserted');

		$this->db->insert('user_group', ['user_id' => $this->user_id, 'group_id' => $group_id]);
	}

	private function catalogue(string $slug): int
	{
		$this->db->insert('permission', ['slug' => $slug, 'description' => 'PHPUnit fixture']);

		return (int) $this->db->insert_id();
	}

	/** @param array<string, mixed> $row The extra column: role. */
	private function grant(array $row): void
	{
		$this->db->insert('role_permission', ['permission_id' => $this->permission_id] + $row);
	}

	/** @param array<string, mixed> $row The extra column: effect. */
	private function exception(array $row): void
	{
		$this->db->insert('user_permission', ['user_id' => $this->user_id, 'permission_id' => $this->permission_id] + $row);
	}

	public function test_a_slug_outside_the_catalogue_abstains(): void
	{
		$this->permission_id = $this->catalogue(self::SLUG_MANAGED);

		$this->assertNull(
			$this->provider->decide($this->user_id, self::SLUG_UNMANAGED),
			'a slug no layer defines must abstain so the seam can fall back to the legacy gate',
		);
	}

	public function test_a_catalogued_slug_with_no_grant_denies(): void
	{
		$this->permission_id = $this->catalogue(self::SLUG_MANAGED);

		$this->assertFalse($this->provider->decide($this->user_id, self::SLUG_MANAGED));
	}

	public function test_a_grant_on_one_of_the_users_groups_allows(): void
	{
		$this->permission_id = $this->catalogue(self::SLUG_MANAGED);
		$this->grant(['role' => self::ROLE_GROUP]);

		$this->assertTrue($this->provider->decide($this->user_id, self::SLUG_MANAGED));
	}

	public function test_a_personal_deny_wins_over_a_grant_on_the_users_group(): void
	{
		$this->permission_id = $this->catalogue(self::SLUG_MANAGED);
		$this->grant(['role' => self::ROLE_GROUP]);
		$this->exception(['effect' => 'deny']);

		$this->assertFalse($this->provider->decide($this->user_id, self::SLUG_MANAGED));
	}

	public function test_a_personal_allow_grants_without_a_grant_on_the_users_group(): void
	{
		$this->permission_id = $this->catalogue(self::SLUG_MANAGED);
		$this->exception(['effect' => 'allow']);

		$this->assertTrue($this->provider->decide($this->user_id, self::SLUG_MANAGED));
	}

	public function test_an_effect_value_outside_allow_and_deny_denies(): void
	{
		$this->permission_id = $this->catalogue(self::SLUG_MANAGED);
		$this->exception(['effect' => 'maybe']);

		$this->assertFalse($this->provider->decide($this->user_id, self::SLUG_MANAGED));
	}

	public function test_an_unidentified_caller_denies_a_catalogued_slug(): void
	{
		$this->permission_id = $this->catalogue(self::SLUG_MANAGED);

		$this->assertFalse($this->provider->decide(null, self::SLUG_MANAGED));
	}

	public function test_the_seam_uses_the_legacy_gate_for_an_unmanaged_slug(): void
	{
		$this->permission_id = $this->catalogue(self::SLUG_MANAGED);

		$seam = new MGR_Auth();
		$seam->register_provider($this->provider);

		$this->assertTrue(
			$seam->can($this->user_id, self::SLUG_UNMANAGED, ['group' => self::ROLE_GROUP]),
			'an unmanaged slug falls back to the group the route declares',
		);
		$this->assertFalse(
			$seam->can($this->user_id, self::SLUG_UNMANAGED, ['group' => 'phpunit_rbac_absent']),
			'an unmanaged slug still denies a group the caller does not hold',
		);
	}

	public function test_the_seam_lets_the_catalogue_decide_over_the_legacy_gate(): void
	{
		$this->permission_id = $this->catalogue(self::SLUG_MANAGED);

		$seam = new MGR_Auth();
		$seam->register_provider($this->provider);

		$this->assertFalse(
			$seam->can($this->user_id, self::SLUG_MANAGED, ['group' => self::ROLE_GROUP]),
			'a catalogued slug with no grant denies even when the legacy group would pass',
		);

		$this->exception(['effect' => 'allow']);

		$this->assertTrue(
			$seam->can($this->user_id, self::SLUG_MANAGED, ['group' => 'phpunit_rbac_absent']),
			'a personal allow grants without the legacy group',
		);
	}
}
