<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The database layers of a setting: global (scope_key ''), one module
 * (scope_key = module name) or one user (scope_key = user id as a string).
 */
class Setting_value extends MY_Model
{
	public const TABLE = 'settings_value';

	protected string $table_name = self::TABLE;

	public function __construct()
	{
		// No last_update column: the base model would stamp one that does not exist.
		$this->use_last_update = false;

		parent::__construct();
	}

	/** The one row for (scope, scope_key, key), or null. */
	public function get_one(string $scope, string $scope_key, string $key): ?array
	{
		return $this->get_where(['scope' => $scope, 'scope_key' => $scope_key, 'key' => $key]);
	}

	/**
	 * Rows of one scope, ordered by key; `$key` narrows it to one key.
	 *
	 * @return ?array Rows, or null when the query failed.
	 */
	public function get_by_scope(string $scope, string $scope_key, ?string $key = null): ?array
	{
		$where = ['scope' => $scope, 'scope_key' => $scope_key];
		if ($key !== null) {
			$where['key'] = $key;
		}

		return $this->get_all(
			where: $where,
			order_by: 'key ASC',
		);
	}

	/** Creates the row and returns its id, or false when the write failed. */
	public function insert_value(
		string $scope,
		string $scope_key,
		string $key,
		string $type,
		string $value,
		string $now,
	): int|string|bool {
		return $this->insert([
			'scope' => $scope,
			'scope_key' => $scope_key,
			'key' => $key,
			'type' => $type,
			'value' => $value,
			'created_at' => $now,
			'updated_at' => $now,
		]);
	}

	/** Overwrites one row's type, value and updated_at. */
	public function update_value(int $id, string $type, string $value, string $now): bool
	{
		return $this->update_where(
			['type' => $type, 'value' => $value, 'updated_at' => $now],
			['id' => $id],
		);
	}

	public function delete_value(string $scope, string $scope_key, string $key): bool
	{
		return $this->delete_where(['scope' => $scope, 'scope_key' => $scope_key, 'key' => $key]);
	}
}
