<?php

/**
 * Boots the module inside the consumer project and pins the SAML configuration
 * every case shares, so a test only states what it changes.
 */
abstract class SamlTestCase extends CITestCase
{
	protected Saml_response_factory $factory;

	protected function setUp(): void
	{
		parent::setUp();

		// The toolkit builds its own URL from the server environment; pin it so a
		// Destination comparison is a fact of the fixture, not of the machine.
		$_SERVER['REQUEST_URI']  = '/auth/saml/acs';
		$_SERVER['HTTP_HOST']    = 'sp.example.test';
		$_SERVER['SERVER_PORT']  = '443';
		$_SERVER['SCRIPT_NAME']  = '/index.php';
		unset($_SERVER['QUERY_STRING'], $_SERVER['PATH_INFO']);

		$this->factory = new Saml_response_factory();

		$ci = get_instance();
		$ci->load->library([
			'saml/saml_settings_lib',
			'saml/saml_response_lib',
			'saml/saml_replay_lib',
			'saml/saml_metadata_lib',
			'saml/saml_identity_lib',
		]);

		$this->configure([
			'saml_sp_entity_id'                  => Saml_response_factory::SP_ENTITY_ID,
			'saml_sp_acs_url'                    => Saml_response_factory::ACS_URL,
			'saml_sp_base_url'                   => 'https://sp.example.test',
			'saml_sp_sls_url'                    => null,
			'saml_sp_x509cert'                   => null,
			'saml_sp_private_key'                => null,
			'saml_sign_authn_requests'           => false,
			'saml_signature_target'              => 'assertion',
			'saml_want_assertions_encrypted'     => false,
			'saml_require_destination'           => true,
			'saml_relax_destination_validation'  => false,
			'saml_idp_metadata'                  => [
				'idp' => [
					'entityId'             => Saml_response_factory::IDP_ENTITY_ID,
					'singleSignOnService'  => [
						'url'     => 'https://idp.example.test/sso',
						'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
					],
					'x509cert'             => $this->factory->certificate_body(),
				],
			],
			'saml_idp_metadata_url'              => null,
			'saml_idp_metadata_file'             => null,
			'saml_attr_email'                    => ['mail'],
			'saml_attr_name'                     => ['displayName'],
			'saml_attr_groups'                   => ['groups'],
			'saml_group_denylist'                => [],
			'saml_group_map'                     => [],
			'saml_nameid_as_email'               => true,
			'saml_provision_users'               => false,
			'saml_default_group'                 => null,
			'saml_default_relay_state'           => '/',
			'saml_relay_state_hosts'             => [],
			'saml_replay_grace'                  => 300,
			'saml_replay_max_rows'               => 5000,
		]);

		$ci->saml_settings_lib->reset();

		$this->clear_replay_store();
	}

	/** @param array<string, mixed> $values */
	protected function configure(array $values): void
	{
		$config = get_instance()->config;

		foreach ($values as $key => $value) {
			$config->set_item($key, $value);
		}

		get_instance()->saml_settings_lib->reset();
	}

	protected function clear_replay_store(): void
	{
		$ci = get_instance();
		$ci->load->database();
		$ci->db->query('DELETE FROM saml_assertion_replay WHERE id > 0');
	}

	protected function replay_rows(): int
	{
		$ci  = get_instance();
		$ci->load->database();
		$row = $ci->db->query('SELECT COUNT(*) AS total FROM saml_assertion_replay')->row_array();

		return (int) ($row['total'] ?? 0);
	}
}
