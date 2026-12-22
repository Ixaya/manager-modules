<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Who uses a stored file. Another module records a row when it puts a file's
 * token in its own data, so a delete can name the callers it would break.
 */
class Media_reference extends MY_Model
{
	public function __construct()
	{
		// No last_update column: the base model would stamp one that does not exist.
		$this->use_last_update = false;

		parent::__construct();
	}

	/**
	 * The modules using one file, each with how many owners it is attached to.
	 *
	 * @return ?array Rows of `module` and `total`, or null when the query failed.
	 */
	public function modules_for_file(int $file_id): ?array
	{
		$this->my_db->select('module, COUNT(*) AS total');
		$this->my_db->where(['file_id' => $file_id]);
		$this->my_db->group_by('module');
		$this->my_db->order_by('module', 'ASC');

		$query = $this->my_db->get($this->table_name);

		return $query === false ? null : $query->result_array();
	}

	/** How many rows point at one file. */
	public function count_for_file(int $file_id): int
	{
		$count = $this->my_db->where(['file_id' => $file_id])->count_all_results($this->table_name);

		return $count === false ? 0 : (int) $count;
	}

	/** Records one use; a repeat of the same tuple is not an error and adds nothing. */
	public function add(int $file_id, string $module, string $owner_type, string $owner_id): bool
	{
		$where = [
			'file_id' => $file_id,
			'module' => $module,
			'owner_type' => $owner_type,
			'owner_id' => $owner_id,
		];

		if ($this->count_search($where) > 0) {
			return true;
		}

		return $this->insert($where + ['created_at' => mgr_get_now_date_time_sql_format()]) !== false;
	}

	/** Removes one use; true when the statement ran. */
	public function remove(int $file_id, string $module, string $owner_type, string $owner_id): bool
	{
		return $this->delete_where([
			'file_id' => $file_id,
			'module' => $module,
			'owner_type' => $owner_type,
			'owner_id' => $owner_id,
		]);
	}

	/** How many rows the exact conditions match. */
	private function count_search(array $where): int
	{
		$count = $this->my_db->where($where)->count_all_results($this->table_name);

		return $count === false ? 0 : (int) $count;
	}
}
