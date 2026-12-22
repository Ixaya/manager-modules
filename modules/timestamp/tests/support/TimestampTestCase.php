<?php

/**
 * Shared fixture: two real users at the two group levels the scaffold ships, an
 * empty table of seals, and the TSA configuration each case states for itself.
 *
 * The permission is written the way a project writes it — through the module's
 * own rule or its resolver — so the suite never proves access by being an
 * administrator.
 */
abstract class TimestampTestCase extends CITestCase
{
	protected const MEMBER_IDENTITY = 'timestamp-member@example.com';
	protected const ADMIN_IDENTITY  = 'timestamp-admin@example.com';
	protected const PASSWORD        = 'Timestamp123!';

	/** The TSA a case stamps against when it says nothing else. */
	protected const TSA_URL = 'https://tsa.example.test/';

	protected static int $member_id = 0;
	protected static int $admin_id = 0;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		self::$member_id = self::timestamp_make_user(self::MEMBER_IDENTITY, (int) GROUP_MEMBER_ID);
		self::$admin_id = self::timestamp_make_user(self::ADMIN_IDENTITY, (int) GROUP_ADMIN_ID);
	}

	protected function setUp(): void
	{
		parent::setUp();

		$this->timestamp_clear();
		$this->timestamp_configure();
	}

	protected function tearDown(): void
	{
		$this->timestamp_clear();
		$this->timestamp_configure();

		parent::tearDown();
	}

	/**
	 * Writes the TSA settings a case exercises, over the shipped defaults.
	 *
	 * @param array<string, mixed> $settings Any of url, policy, algorithm, timeout, transport, abilities.
	 */
	protected function timestamp_configure(array $settings = []): void
	{
		$config = get_instance()->config;

		$config->set_item('timestamp_tsa_url', $settings['url'] ?? self::TSA_URL);
		$config->set_item('timestamp_tsa_username', '');
		$config->set_item('timestamp_tsa_password', '');
		$config->set_item('timestamp_policy', $settings['policy'] ?? '');
		$config->set_item('timestamp_digest_algorithm', $settings['algorithm'] ?? 'sha256');
		$config->set_item('timestamp_timeout', $settings['timeout'] ?? 10);
		$config->set_item('timestamp_transport', $settings['transport'] ?? Timestamp_tsa_fixture::granting());
		$config->set_item('timestamp_ability_resolver', $settings['resolver'] ?? null);
		$config->set_item('timestamp_abilities', $settings['abilities'] ?? [
			Timestamp_access::STAMP => ['groups' => [], 'level' => LEVEL_ADMIN],
			Timestamp_access::VERIFY => ['groups' => [], 'level' => LEVEL_ADMIN],
		]);
	}

	/** The shipped configuration: neither ability is granted to anybody. */
	protected function timestamp_revoke_all(): void
	{
		$this->timestamp_configure([
			'abilities' => [
				Timestamp_access::STAMP => ['groups' => [], 'level' => null],
				Timestamp_access::VERIFY => ['groups' => [], 'level' => null],
			],
		]);
	}

	/** Empties the module's own table between tests; this is a fixture, not a purge. */
	protected function timestamp_clear(): void
	{
		$this->db->query('DELETE FROM timestamp_seal WHERE id > 0');
	}

	protected function timestamp_count(): int
	{
		return (int) $this->db->count_all_results('timestamp_seal');
	}

	/** One stored row as the database has it, token included. */
	protected function timestamp_row(int $id): array
	{
		$row = $this->db->where('id', $id)->get('timestamp_seal')->row_array();

		return is_array($row) ? $row : [];
	}

	/** The bytes of a stored token, decoded the way the model does. */
	protected function timestamp_token(int $id): string
	{
		return get_instance()->timestamp_seal->token_bytes($this->timestamp_row($id));
	}

	/**
	 * Rewrites a stored token straight through the connection.
	 *
	 * The append-only guard is in the model, so this is what an attacker with
	 * database access would do; the seal is expected to notice.
	 */
	protected function timestamp_rewrite_token(int $id, string $token): void
	{
		[$expression, $argument] = get_instance()->timestamp_seal->binary_binding($token);

		$this->db->query("UPDATE timestamp_seal SET token = {$expression} WHERE id = ?", [$argument, $id]);
	}

	protected function timestamp_lib(): Timestamp_lib
	{
		$ci = get_instance();
		$ci->load->library('timestamp/timestamp_lib');

		return $ci->timestamp_lib;
	}

	/** Creates (or recreates) one active user in $group_id and returns its id. */
	protected static function timestamp_make_user(string $identity, int $group_id): int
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
			['first_name' => 'Timestamp', 'last_name' => 'Fixture'],
		);

		if ($user_id === false) {
			throw new RuntimeException("timestamp fixture: could not create {$identity}.");
		}

		get_instance()->ion_auth_model->activate((int) $user_id);
		get_instance()->ion_auth_model->add_to_group($group_id, (int) $user_id);

		return (int) $user_id;
	}
}
