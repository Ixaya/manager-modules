<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Who changed which setting, when, and from what to what. A secret's old and
 * new value are stored masked, never in clear: the trail must not become a
 * second copy of the secret.
 */
class Setting_audit extends MY_Model
{
	public const TABLE = 'settings_audit';

	protected string $table_name = self::TABLE;

	public function __construct()
	{
		$this->use_last_update = false;

		parent::__construct();
	}

	/** @param string|null $old_value Rendered for the trail by the caller, already masked for a secret. */
	public function record(
		string $key,
		string $scope,
		string $scope_key,
		int $actor_id,
		?string $old_value,
		?string $new_value,
	): bool {
		return (bool) $this->insert([
			'key' => $key,
			'scope' => $scope,
			'scope_key' => $scope_key,
			'actor_id' => $actor_id,
			'old_value' => $old_value,
			'new_value' => $new_value,
			'changed_at' => mgr_get_now_date_time_sql_format(),
		]);
	}

	/**
	 * The trail of one key, newest first.
	 *
	 * @return ?array Rows, or null when the query failed.
	 */
	public function get_by_key(string $key, int $limit = 20): ?array
	{
		return $this->get_all(
			where: ['key' => $key],
			limit: $limit,
			order_by: 'changed_at DESC, id DESC',
		);
	}

	/** @return ?int Rows removed, or null when the query failed. */
	public function prune(string $cutoff): ?int
	{
		if (!$this->delete_where(['changed_at <' => $cutoff])) {
			return null;
		}

		return $this->affected_rows();
	}
}
