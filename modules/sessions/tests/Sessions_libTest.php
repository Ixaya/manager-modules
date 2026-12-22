<?php

/**
 * The rules of the module, run against the project's own database: what a
 * sign-in leaves behind, which session is "this one", and what closing one
 * device does to the others.
 */
final class Sessions_libTest extends AuthTestCase
{
	private const IDENTITY = 'sessions-fixture@example.com';
	private const OTHER_IDENTITY = 'sessions-other@example.com';

	private static int $user_id;
	private static int $other_user_id;
	private static Sessions_lib $sessions;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		$ci = get_instance();
		$ci->load->library('sessions/sessions_lib');

		self::$sessions = $ci->sessions_lib;
		self::$user_id = self::create_active_user(self::IDENTITY);
		self::$other_user_id = self::create_active_user(self::OTHER_IDENTITY);

		self::clear_rows();
	}

	public static function tearDownAfterClass(): void
	{
		self::clear_rows();
	}

	protected function setUp(): void
	{
		parent::setUp();

		self::clear_rows();
	}

	public function test_a_sign_in_leaves_method_ip_and_device(): void
	{
		$id = self::record('session-oidc-0001', self::$user_id, 'oidc');

		$row = $this->fetch_row($id);
		$this->assertSame('oidc', $row['auth_method']);
		$this->assertSame('127.0.0.1', $row['ip']);
		$this->assertSame(Sessions_device::UNKNOWN, $row['device_label']);
		$this->assertNull($row['revoked_at']);
	}

	public function test_an_unknown_method_is_refused(): void
	{
		$this->expectException(InvalidArgumentException::class);

		self::$sessions->record_login(self::$user_id, 'magic', 'session-magic-0001');
	}

	public function test_three_sign_ins_leave_three_rows_in_the_history(): void
	{
		self::record('session-pass-0001', self::$user_id, 'password');
		self::record('session-pass-0002', self::$user_id, 'password');
		self::record('session-pass-0003', self::$user_id, 'passkey');

		$history = self::$sessions->history(self::$user_id);

		$this->assertIsArray($history);
		$this->assertCount(3, $history);
		$this->assertSame(['passkey', 'password', 'password'], array_column($history, 'auth_method'));
		$this->assertArrayNotHasKey('session_id', $history[0]);
	}

	public function test_the_list_marks_the_current_session_and_orders_by_activity(): void
	{
		$older = self::record('session-order-0001', self::$user_id, 'password');
		$newer = self::record('session-order-0002', self::$user_id, 'password');

		$this->db->where('id', $older)->update('user_session', ['last_seen_at' => date('Y-m-d H:i:s', time() - 600)]);

		$sessions = self::$sessions->list_active(self::$user_id, 'session-order-0002');

		$this->assertIsArray($sessions);
		$this->assertCount(2, $sessions);
		$this->assertSame($newer, $sessions[0]['id']);
		$this->assertTrue($sessions[0]['current']);
		$this->assertFalse($sessions[1]['current']);
		$this->assertArrayNotHasKey('session_id', $sessions[0]);
	}

	public function test_revoking_one_session_leaves_the_others_and_the_current_one(): void
	{
		self::create_session_row('session-revoke-0001');
		self::create_session_row('session-revoke-0002');
		self::create_session_row('session-revoke-0003');

		$closed = self::record('session-revoke-0001', self::$user_id, 'password');
		$current = self::record('session-revoke-0002', self::$user_id, 'password');
		$other = self::record('session-revoke-0003', self::$user_id, 'password');

		$this->assertTrue(self::$sessions->revoke(self::$user_id, $closed, 'session-revoke-0002'));

		// The session row is gone, which is what actually signs the device out.
		$this->assertSame(0, $this->count_session_rows('session-revoke-0001'));
		$this->assertSame(1, $this->count_session_rows('session-revoke-0002'));
		$this->assertSame(1, $this->count_session_rows('session-revoke-0003'));

		$this->assertNotNull($this->fetch_row($closed)['revoked_at']);
		$this->assertNull($this->fetch_row($current)['revoked_at']);
		$this->assertNull($this->fetch_row($other)['revoked_at']);

		$active = self::$sessions->list_active(self::$user_id, 'session-revoke-0002');
		$this->assertIsArray($active);
		$this->assertCount(2, $active);
	}

	public function test_the_session_doing_the_request_cannot_be_revoked(): void
	{
		$current = self::record('session-current-0001', self::$user_id, 'password');

		$this->assertFalse(self::$sessions->revoke(self::$user_id, $current, 'session-current-0001'));
		$this->assertNull($this->fetch_row($current)['revoked_at']);
	}

	public function test_revoking_the_others_keeps_only_the_current_session(): void
	{
		self::create_session_row('session-others-0001');
		self::create_session_row('session-others-0002');
		self::create_session_row('session-others-0003');

		self::record('session-others-0001', self::$user_id, 'password');
		self::record('session-others-0002', self::$user_id, 'password');
		$current = self::record('session-others-0003', self::$user_id, 'password');

		$this->assertSame(2, self::$sessions->revoke_others(self::$user_id, 'session-others-0003'));

		$this->assertSame(1, $this->count_session_rows('session-others-0003'));
		$this->assertSame(0, $this->count_session_rows('session-others-0001'));
		$this->assertSame(0, $this->count_session_rows('session-others-0002'));

		$active = self::$sessions->list_active(self::$user_id, 'session-others-0003');
		$this->assertIsArray($active);
		$this->assertCount(1, $active);
		$this->assertSame($current, $active[0]['id']);
		$this->assertTrue($active[0]['current']);
	}

	public function test_a_user_cannot_revoke_a_session_of_another_user(): void
	{
		self::create_session_row('session-foreign-0001');
		$foreign = self::record('session-foreign-0001', self::$other_user_id, 'password');

		$this->assertFalse(self::$sessions->revoke(self::$user_id, $foreign, 'session-mine-0001'));

		$this->assertSame(1, $this->count_session_rows('session-foreign-0001'));
		$this->assertNull($this->fetch_row($foreign)['revoked_at']);
		$this->assertSame([], self::$sessions->list_active(self::$user_id));
	}

	public function test_seeing_another_users_sessions_needs_the_admin_level(): void
	{
		$this->assertFalse(self::$sessions->can_see_others(self::$user_id));

		self::$auth->add_to_group((int) GROUP_ADMIN_ID, self::$user_id);

		try {
			$this->assertTrue(self::$sessions->can_see_others(self::$user_id));
			$this->assertGreaterThanOrEqual(LEVEL_ADMIN, self::$sessions->user_level(self::$user_id));
		} finally {
			self::$auth->remove_from_group((int) GROUP_ADMIN_ID, self::$user_id);
		}

		$this->assertFalse(self::$sessions->can_see_others(self::$user_id));
	}

	public function test_the_purge_never_removes_a_live_session(): void
	{
		$live = self::record('session-live-0001', self::$user_id, 'password');
		$stale = self::record('session-stale-0001', self::$user_id, 'password');
		$recently_closed = self::record('session-closed-0001', self::$user_id, 'password');
		$long_closed = self::record('session-closed-0002', self::$user_id, 'password');

		$this->db->where('id', $stale)->update('user_session', ['last_seen_at' => date('Y-m-d H:i:s', time() - 3 * 3600)]);
		$this->db->where('id', $recently_closed)->update('user_session', ['revoked_at' => date('Y-m-d H:i:s', time() - 3600)]);
		$this->db->where('id', $long_closed)->update('user_session', ['revoked_at' => date('Y-m-d H:i:s', time() - 400 * 86400)]);

		$purged = self::$sessions->purge();

		$this->assertIsArray($purged);
		$this->assertSame(1, $purged['expired']);
		$this->assertSame(1, $purged['revoked']);

		$this->assertNotNull($this->fetch_row($live));
		$this->assertNull($this->fetch_row($stale));
		$this->assertNotNull($this->fetch_row($recently_closed));
		$this->assertNull($this->fetch_row($long_closed));
	}

	/** Records a sign-in and returns the row id. */
	private static function record(string $session_id, int $user_id, string $auth_method): int
	{
		$id = self::$sessions->record_login($user_id, $auth_method, $session_id);
		self::assertIsInt($id, "record_login('{$session_id}') did not return an id");

		return $id;
	}

	/** A session row the framework's driver would read, with no data in it. */
	private static function create_session_row(string $session_id): void
	{
		$ci = get_instance();
		$ci->db->insert('ci_sessions', [
			'id' => $session_id,
			'ip_address' => '127.0.0.1',
			'timestamp' => time(),
			'data' => '',
		]);
	}

	private static function clear_rows(): void
	{
		$ci = get_instance();
		$ci->db->where_in('user_id', [self::$user_id, self::$other_user_id])->delete('user_session');
		$ci->db->like('id', 'session-', 'after')->delete('ci_sessions');
	}

	private function fetch_row(int $id): ?array
	{
		return $this->db->get_where('user_session', ['id' => $id])->row_array();
	}

	private function count_session_rows(string $session_id): int
	{
		return $this->db->get_where('ci_sessions', ['id' => $session_id])->num_rows();
	}
}
