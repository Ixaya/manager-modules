<?php

/**
 * Attributes → the shared identity contract → the local account. The groups the
 * IdP sends land in the framework's own groups, which is what the RBAC resolver
 * reads: no second permission system is created here.
 */
class SamlIdentityLibTest extends SamlTestCase
{
	private const USER_EMAIL = 'pedro.saml@example.test';

	public function test_attributes_become_the_shared_identity_contract(): void
	{
		$identity = get_instance()->saml_identity_lib->identity(
			'_name-id-1',
			'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
			[
				'mail'        => ['Pedro.SAML@Example.test'],
				'displayName' => ['Pedro Saml'],
				'groups'      => ['admins', 'deny-everyone'],
			]
		);

		$this->assertSame(Saml_identity_lib::CONTRACT_KEYS, array_keys($identity));
		$this->assertSame('_name-id-1', $identity['external_id']);
		$this->assertSame('pedro.saml@example.test', $identity['email'], 'the e-mail is normalised, not echoed');
		$this->assertSame('Pedro Saml', $identity['name']);
		$this->assertSame(['admins', 'deny-everyone'], $identity['groups']);
	}

	public function test_the_group_denylist_and_the_idp_to_local_mapping_are_applied(): void
	{
		$this->configure([
			'saml_group_denylist' => ['deny-everyone'],
			'saml_group_map'      => ['okta-admins' => 'admins'],
		]);

		$identity = get_instance()->saml_identity_lib->identity(
			'',
			'',
			[
				'mail'   => ['pedro.saml@example.test'],
				'groups' => ['okta-admins', 'deny-everyone'],
			]
		);

		$this->assertSame(['admins'], $identity['groups']);
	}

	public function test_an_assertion_without_a_usable_email_is_refused(): void
	{
		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('identity_mapping_failed');

		get_instance()->saml_identity_lib->identity('', '', ['displayName' => ['Pedro']]);
	}

	public function test_an_unknown_email_is_refused_when_provisioning_is_off(): void
	{
		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('provisioning_disabled');

		get_instance()->saml_identity_lib->resolve([
			'external_id' => '_name-id-2',
			'email'       => 'nobody.saml@example.test',
			'name'        => 'Nobody',
			'groups'      => [],
		]);
	}

	public function test_an_existing_account_gets_the_groups_the_idp_sends(): void
	{
		$ci = get_instance();
		$ci->load->model('ion_auth_model');

		$this->fixture_group('admins');
		$user_id = $this->fixture_user();

		$this->assertFalse($ci->ion_auth_model->in_group('admins', $user_id), 'the fixture starts outside the group');

		$resolved = $ci->saml_identity_lib->resolve([
			'external_id' => '_name-id-3',
			'email'       => self::USER_EMAIL,
			'name'        => 'Pedro Saml',
			'groups'      => ['admins'],
		]);

		$this->assertSame(['user', 'linked', 'created', 'groups_added'], array_keys($resolved), 'the OIDC contract shape');
		$this->assertSame($user_id, (int) $resolved['user']->id);
		$this->assertTrue($resolved['linked']);
		$this->assertFalse($resolved['created']);
		$this->assertSame(1, $resolved['groups_added']);
		$this->assertTrue($ci->ion_auth_model->in_group('admins', $user_id), 'the IdP group became a framework group');
	}

	public function test_an_inactive_account_is_refused(): void
	{
		$ci = get_instance();
		$ci->load->model('ion_auth_model');

		$user_id = $this->fixture_user();
		$ci->ion_auth_model->deactivate($user_id);

		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('user_inactive');

		$ci->saml_identity_lib->resolve([
			'external_id' => '_name-id-5',
			'email'       => self::USER_EMAIL,
			'name'        => 'Pedro Saml',
			'groups'      => [],
		]);
	}

	public function test_provisioning_creates_an_active_account_with_the_default_group(): void
	{
		$ci = get_instance();
		$ci->load->model('ion_auth_model');

		$this->configure([
			'saml_provision_users' => true,
			'saml_default_group'   => 'members',
		]);

		$this->fixture_group('members');
		$this->delete_user_if_exists($ci, self::USER_EMAIL);

		$user = $ci->saml_identity_lib->resolve([
			'external_id' => '_name-id-4',
			'email'       => self::USER_EMAIL,
			'name'        => 'Pedro Saml',
			'groups'      => ['admins'],
		]);

		$user = $user['user'];

		$this->assertGreaterThan(0, (int) $user->id);
		$this->assertSame(self::USER_EMAIL, $user->email);
		$this->assertSame(1, (int) $user->active, 'the IdP already proved the address, so no activation dance');
		$this->assertTrue($ci->ion_auth_model->in_group('members', (int) $user->id));
	}

	private function fixture_group(string $name): void
	{
		$ci = get_instance();

		if (!isset($ci->ion_auth_model->where('name', $name)->groups()->row()->id)) {
			$ci->ion_auth_model->create_group($name);
		}
	}

	private function fixture_user(): int
	{
		$ci = get_instance();

		$this->delete_user_if_exists($ci, self::USER_EMAIL);

		$id = $ci->ion_auth_model->register(self::USER_EMAIL, 'FixturePass123!', self::USER_EMAIL);

		$this->assertNotFalse($id, 'fixture register failed');
		$ci->ion_auth_model->activate((int) $id);

		return (int) $id;
	}

	private function delete_user_if_exists(object $ci, string $identity): void
	{
		$id = $ci->ion_auth_model->get_user_id_from_identity($identity);

		if ($id) {
			$ci->ion_auth_model->delete_user((int) $id);
		}
	}
}
