<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * One row per successful sign-in: the session it opened, the device it came
 * from, how the user proved who they are, and when it was last seen or revoked.
 */
class User_session extends MY_Model
{
	/** Table the framework's database session driver writes, when the project did not rename it. */
	public const DEFAULT_SESSION_TABLE = 'ci_sessions';

	/** Columns a caller may see: the session id is a bearer value and never leaves the model. */
	public const PUBLIC_FIELDS = 'id, ip, user_agent, device_label, auth_method, created_at, last_seen_at, revoked_at';

	public function __construct()
	{
		// No last_update column: the base model would stamp one that does not exist.
		$this->use_last_update = false;

		parent::__construct();
	}

	/**
	 * Active rows of one user, most recent activity first.
	 *
	 * @return ?array Rows, or null when the query failed.
	 */
	public function get_active_by_user(int $user_id, string $since): ?array
	{
		return $this->get_all(
			fields: self::PUBLIC_FIELDS . ', session_id',
			where: ['user_id' => $user_id, 'revoked_at' => null, 'last_seen_at >=' => $since],
			order_by: 'last_seen_at DESC, id DESC',
		);
	}

	/** Login history of one user, newest first. */
	public function get_history_by_user(int $user_id, int $limit): ?array
	{
		return $this->get_all(
			fields: self::PUBLIC_FIELDS,
			where: ['user_id' => $user_id],
			limit: $limit,
			order_by: 'created_at DESC, id DESC',
		);
	}

	/** One row, only when it belongs to $user_id. */
	public function get_for_user(int $id, int $user_id): ?array
	{
		return $this->get_where(['id' => $id, 'user_id' => $user_id]);
	}

	/** The row bound to a session id, or null. */
	public function get_by_session_id(string $session_id): ?array
	{
		return $this->get_where(['session_id' => $session_id]);
	}

	/** Stamps last_seen_at on the row bound to a session id. */
	public function touch_by_session_id(string $session_id): bool
	{
		return $this->update_where(
			['last_seen_at' => mgr_get_now_date_time_sql_format()],
			['session_id' => $session_id, 'revoked_at' => null],
		);
	}

	/**
	 * Marks one row revoked and deletes the session it named, in one transaction:
	 * the row alone does not log anybody out.
	 */
	public function revoke(int $id, string $session_id): bool
	{
		$this->my_db->trans_start();

		$this->delete_sessions([$session_id]);
		$this->update_where(
			['revoked_at' => mgr_get_now_date_time_sql_format()],
			['id' => $id, 'revoked_at' => null],
		);

		$this->my_db->trans_complete();

		return (bool) $this->my_db->trans_status();
	}

	/**
	 * Marks several rows revoked and deletes their sessions, in one transaction.
	 *
	 * @param array<int, int>    $ids
	 * @param array<int, string> $session_ids
	 */
	public function revoke_many(array $ids, array $session_ids): bool
	{
		if ($ids === []) {
			return true;
		}

		$this->my_db->trans_start();

		$this->delete_sessions($session_ids);

		$revoked_at = mgr_get_now_date_time_sql_format();
		foreach ($ids as $id) {
			// A user's open sessions are few: one guarded UPDATE per row keeps the
			// compare-and-set (revoked_at IS NULL) that `where_in` cannot express.
			if (!$this->update_where(['revoked_at' => $revoked_at], ['id' => $id, 'revoked_at' => null])) {
				$this->my_db->trans_rollback();

				return false;
			}
		}

		$this->my_db->trans_complete();

		return (bool) $this->my_db->trans_status();
	}

	/** Deletes the session rows the framework's session driver would read. */
	public function delete_sessions(array $session_ids): bool
	{
		if ($session_ids === []) {
			return true;
		}

		return $this->my_db->where_in('id', $session_ids)->delete($this->session_table()) !== false;
	}

	/** Removes this user's rows revoked before $cutoff. @return ?int Rows removed, or null when the query failed. */
	public function purge_revoked(string $cutoff): ?int
	{
		if (!$this->delete_where(['revoked_at <' => $cutoff])) {
			return null;
		}

		return $this->affected_rows();
	}

	/** Removes rows no longer seen since $cutoff that were never explicitly revoked. @return ?int Rows removed, or null when the query failed. */
	public function purge_expired(string $cutoff): ?int
	{
		if (!$this->delete_where(['revoked_at' => null, 'last_seen_at <' => $cutoff])) {
			return null;
		}

		return $this->affected_rows();
	}

	/** The table name the database session driver uses (`sess_save_path`), as configured. */
	public function session_table(): string
	{
		$configured = config_item('sessions_table');

		return is_string($configured) && $configured !== '' ? $configured : self::DEFAULT_SESSION_TABLE;
	}
}
