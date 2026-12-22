<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * One row per stored file. The row names the file the server stored, never the
 * one the caller sent: `storage_name` and `storage_uri` are built by the library.
 */
class Media_file extends MY_Model
{
	/** Columns a caller may see. `storage_uri` is a server-built path, never request input. */
	public const PUBLIC_FIELDS = 'id, token, folder, name, storage_name, storage_uri, mime, size_bytes, width, height, scope, tags, uploader_id, created_at, updated_at';

	public function __construct()
	{
		// updated_at is stamped by this model; the base model would write last_update.
		$this->use_last_update = false;

		parent::__construct();
	}

	/** The row a URL token names, or null. */
	public function get_by_token(string $token): ?array
	{
		$row = $this->get_where(['token' => $token], self::PUBLIC_FIELDS);

		return is_array($row) ? $row : null;
	}

	/**
	 * Rows matching the filters, newest first.
	 *
	 * @param array<string, mixed> $where  Exact conditions.
	 * @param int                  $limit  Records per page.
	 * @param int                  $offset Records to skip.
	 * @return ?array Rows, or null when the query failed.
	 */
	public function search(array $where, string $search, int $limit, int $offset): ?array
	{
		$this->apply_media_filters($where, $search);
		$this->my_db->order_by('created_at', 'DESC')->order_by('id', 'DESC');
		$this->my_db->limit($limit, $offset);

		$query = $this->my_db->get($this->table_name);

		return $query === false ? null : $query->result_array();
	}

	/**
	 * How many rows the same filters match.
	 *
	 * @param array<string, mixed> $where Exact conditions.
	 * @return ?int Count, or null when the query failed.
	 */
	public function count_search(array $where, string $search): ?int
	{
		$this->apply_media_filters($where, $search);

		$count = $this->my_db->count_all_results($this->table_name);

		return $count === false ? null : (int) $count;
	}

	/** Bytes held by one scope; 0 when it holds nothing. */
	public function total_bytes(string $scope): int
	{
		$this->my_db->select_sum('size_bytes', 'total');
		$this->my_db->where(['scope' => $scope]);

		$query = $this->my_db->get($this->table_name);
		if ($query === false) {
			return 0;
		}

		$row = $query->row_array();

		return (int) ($row['total'] ?? 0);
	}

	/**
	 * The projected columns plus the exact conditions and the free-text match
	 * on name, tags and folder, grouped so a filter cannot be OR-ed away.
	 *
	 * @param array<string, mixed> $where Exact conditions.
	 */
	private function apply_media_filters(array $where, string $search): void
	{
		$this->apply_common_filters(self::PUBLIC_FIELDS);

		if ($where !== []) {
			$this->my_db->where($where);
		}

		if ($search !== '') {
			$this->my_db->group_start();
			$this->my_db->like('name', $search);
			$this->my_db->or_like('tags', $search);
			$this->my_db->or_like('folder', $search);
			$this->my_db->group_end();
		}
	}
}
