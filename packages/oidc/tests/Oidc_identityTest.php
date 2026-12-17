<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Oidc_identity.php';

/**
 * The identity half of the module: claims become a local user, the provider's
 * groups become Ion Auth memberships, and the RBAC seam answers from those
 * memberships — not from a role the module invented.
 */
class Oidc_identityTest extends CITestCase
{
	private const ISSUER      = 'https://idp.example.test/realms/phpunit';
	private const SUBJECT     = 'subject-phpunit-oidc';
	private const EMAIL       = 'phpunit_oidc_user@example.test';
	private const GROUP       = 'phpunit_oidc_editors';
	private const OTHER_GROUP = 'phpunit_oidc_auditors';
	private const SLUG        = 'phpunit.oidc.edit';
	private const SLUG_OTHER  = 'phpunit.oidc.audit';
	private const SLUG_UNKNOWN = 'phpunit.oidc.unknown';

	protected function setUp(): void
	{
		$this->load->database();

		if (!$this->db->table_exists('oidc_identity')) {
			$this->markTestSkipped('The oidc_identity table does not exist: run the module migrations first.');
		}

		if (!$this->db->table_exists('permission')) {
			$this->markTestSkipped('The rbac tables do not exist: this test proves the group claim through that module.');
		}

		$this->clean_up();
		$this->seed_groups_and_grants();

		$this->load->library('ion_auth');
	}

	protected function tearDown(): void
	{
		// setUp may have skipped for missing tables; cleaning up then would fail on them.
		if ($this->db->table_exists('oidc_identity') && $this->db->table_exists('permission')) {
			$this->clean_up();
		}
	}

	public function test_claims_link_an_existing_user_by_email_and_apply_its_groups(): void
	{
		$user_id = $this->create_user(self::EMAIL, self::EMAIL);

		$resolved = (new Oidc_identity())->resolve($this->claims([self::GROUP]));

		$this->assertSame($user_id, (int) $resolved['user']->id);
		$this->assertTrue($resolved['linked'], 'the user existed and had to be linked by email');
		$this->assertFalse($resolved['created']);
		$this->assertSame(1, $resolved['groups_added']);

		$link = $this->db->select('user_id, email')->where('issuer', self::ISSUER)->where('subject', self::SUBJECT)->get('oidc_identity')->row();
		$this->assertSame($user_id, (int) $link->user_id, 'the subject must be stored as the mapping key');
		$this->assertSame(self::EMAIL, $link->email);

		$auth = $this->auth();
		$this->assertTrue($auth->can($user_id, self::SLUG), 'the group the claim granted must satisfy rbac can()');
		$this->assertFalse($auth->can($user_id, self::SLUG_OTHER), 'a permission granted to a group the user does not hold must deny');
		$this->assertFalse($auth->can($user_id, self::SLUG_UNKNOWN), 'a slug outside the catalogue falls back to the legacy gate, which denies here');
	}

	public function test_a_second_sign_in_reuses_the_link(): void
	{
		$user_id = $this->create_user(self::EMAIL, self::EMAIL);
		$identity = new Oidc_identity();

		$identity->resolve($this->claims([self::GROUP]));
		$second = $identity->resolve($this->claims([self::GROUP]));

		$this->assertSame($user_id, (int) $second['user']->id);
		$this->assertFalse($second['linked'], 'the link already existed');
		$this->assertSame(0, $second['groups_added'], 'the membership was already there');

		$this->assertSame(
			1,
			$this->db->where('issuer', self::ISSUER)->where('subject', self::SUBJECT)->count_all_results('oidc_identity'),
			'the mapping must not be duplicated'
		);
	}

	public function test_an_unknown_email_with_provisioning_off_is_refused(): void
	{
		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage('no local user matches');

		(new Oidc_identity())->resolve($this->claims([self::GROUP]));
	}

	public function test_provisioning_creates_the_user_in_the_configured_group(): void
	{
		$identity = new Oidc_identity([
			'oidc_auto_provision' => true,
			'oidc_default_groups' => [self::GROUP],
		]);

		$resolved = $identity->resolve($this->claims([self::GROUP]));

		$this->assertTrue($resolved['created']);
		$this->assertGreaterThan(0, (int) $resolved['user']->id);
		$this->assertSame(self::EMAIL, $resolved['user']->email);
		$this->assertTrue($this->auth()->can((int) $resolved['user']->id, self::SLUG));
	}

	public function test_an_inactive_user_is_refused(): void
	{
		$this->create_user(self::EMAIL, self::EMAIL, active: 0);

		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage('is not active');

		(new Oidc_identity())->resolve($this->claims([self::GROUP]));
	}

	public function test_a_provider_group_the_project_does_not_define_is_ignored(): void
	{
		$user_id = $this->create_user(self::EMAIL, self::EMAIL);

		$resolved = (new Oidc_identity())->resolve($this->claims(['realm-role-with-no-local-group']));

		$this->assertSame($user_id, (int) $resolved['user']->id);
		$this->assertSame(0, $resolved['groups_added']);
		$this->assertFalse($this->auth()->can($user_id, self::SLUG));
	}

	public function test_a_mapped_provider_group_grants_what_the_mapped_group_grants(): void
	{
		$user_id = $this->create_user(self::EMAIL, self::EMAIL);

		$identity = new Oidc_identity(['oidc_group_map' => ['realm/editors' => self::OTHER_GROUP]]);
		$identity->resolve($this->claims(['realm/editors']));

		$this->assertTrue($this->auth()->can($user_id, self::SLUG_OTHER), 'the mapped group carries the other permission');
		$this->assertFalse($this->auth()->can($user_id, self::SLUG), 'and not the one its own group carries');
	}

	public function test_an_explicitly_unverified_email_does_not_link_an_existing_user(): void
	{
		$user_id = $this->create_user(self::EMAIL, self::EMAIL);

		try {
			(new Oidc_identity())->resolve($this->claims([self::GROUP], ['email_verified' => false]));
			$this->fail('an explicit email_verified: false must refuse the link');
		} catch (Oidc_exception $exception) {
			$this->assertSame('email_unverified', $exception->error_key);
			$this->assertStringContainsString('unverified', $exception->getMessage());
		}

		$this->assertSame(0, $this->db->where('issuer', self::ISSUER)->count_all_results('oidc_identity'), 'no link may be stored');
		$this->assertSame(0, $this->db->where('user_id', $user_id)->count_all_results('user_group'), 'no group may be applied');
	}

	public function test_an_explicitly_unverified_email_is_not_provisioned(): void
	{
		$identity = new Oidc_identity([
			'oidc_auto_provision' => true,
			'oidc_default_groups' => [self::GROUP],
		]);

		try {
			$identity->resolve($this->claims([self::GROUP], ['email_verified' => false]));
			$this->fail('provisioning must not run for an address the provider calls unverified');
		} catch (Oidc_exception $exception) {
			$this->assertSame('email_unverified', $exception->error_key);
		}

		$this->assertSame(0, $this->db->where('email', self::EMAIL)->count_all_results('user'), 'no local user may be created');
		$this->assertSame(0, $this->db->where('issuer', self::ISSUER)->count_all_results('oidc_identity'));
	}

	public function test_a_verified_email_links_the_existing_user(): void
	{
		$user_id = $this->create_user(self::EMAIL, self::EMAIL);

		$resolved = (new Oidc_identity())->resolve($this->claims([self::GROUP], ['email_verified' => true]));

		$this->assertSame($user_id, (int) $resolved['user']->id);
		$this->assertTrue($resolved['linked']);
	}

	public function test_a_linked_subject_signs_in_even_when_the_email_is_no_longer_verified(): void
	{
		$user_id  = $this->create_user(self::EMAIL, self::EMAIL);
		$identity = new Oidc_identity();

		$identity->resolve($this->claims([self::GROUP]));

		$second = $identity->resolve($this->claims([self::GROUP], ['email_verified' => false]));

		$this->assertSame($user_id, (int) $second['user']->id, 'the identity is issuer+sub, not the email claim');
	}

	/** @param array<int,string> $groups @param array<string,mixed> $extra */
	private function claims(array $groups, array $extra = []): array
	{
		return [
			'iss'    => self::ISSUER,
			'sub'    => self::SUBJECT,
			'email'  => self::EMAIL,
			'groups' => $groups,
		] + $extra;
	}

	private function auth(): MGR_Auth
	{
		require_once MGRPATH . 'libraries/MGR_Auth.php';

		$provider_file = APPPATH . 'modules/rbac/libraries/Rbac_auth_provider.php';

		if (!is_file($provider_file)) {
			$this->markTestSkipped('The rbac module is not installed in this project: the can() assertions need it.');
		}

		require_once $provider_file;

		$auth = new MGR_Auth();
		$auth->register_provider(new Rbac_auth_provider());

		return $auth;
	}

	private function create_user(string $identity, string $email, int $active = 1): int
	{
		$this->db->insert('user', [
			'ip_address' => '127.0.0.1',
			'username'   => $identity,
			'email'      => $email,
			'password'   => '$2y$11$ccccccccccccccccccccccccccccccccccccccccccccccccccccc',
			'created_on' => 1797000000,
			'active'     => $active,
		]);

		$user_id = (int) $this->db->insert_id();
		$this->assertGreaterThan(0, $user_id, 'fixture user not inserted');

		return $user_id;
	}

	private function seed_groups_and_grants(): void
	{
		$this->db->insert('group', ['name' => self::GROUP, 'description' => 'PHPUnit OIDC fixture', 'level' => 5]);

		$this->db->insert('group', ['name' => self::OTHER_GROUP, 'description' => 'PHPUnit OIDC fixture', 'level' => 5]);

		foreach ([self::SLUG => self::GROUP, self::SLUG_OTHER => self::OTHER_GROUP] as $slug => $role) {
			$this->db->insert('permission', ['slug' => $slug, 'description' => 'PHPUnit OIDC fixture']);
			$this->db->insert('role_permission', ['role' => $role, 'permission_id' => (int) $this->db->insert_id()]);
		}
	}

	private function clean_up(): void
	{
		$this->db->where('issuer', self::ISSUER)->delete('oidc_identity');

		foreach ([self::EMAIL] as $email) {
			$user = $this->db->select('id')->where('email', $email)->get('user')->row();

			if (isset($user->id)) {
				$this->db->where('user_id', (int) $user->id)->delete('user_group');
				$this->db->where('id', (int) $user->id)->delete('user');
			}
		}

		foreach ([self::SLUG, self::SLUG_OTHER, self::SLUG_UNKNOWN] as $slug) {
			$permission = $this->db->select('id')->where('slug', $slug)->get('permission')->row();

			if (isset($permission->id)) {
				$this->db->where('permission_id', (int) $permission->id)->delete('role_permission');
				$this->db->where('id', (int) $permission->id)->delete('permission');
			}
		}

		foreach ([self::GROUP, self::OTHER_GROUP] as $name) {
			$group = $this->db->select('id')->where('name', $name)->get('group')->row();

			if (isset($group->id)) {
				$this->db->where('group_id', (int) $group->id)->delete('user_group');
				$this->db->where('id', (int) $group->id)->delete('group');
			}
		}
	}
}
