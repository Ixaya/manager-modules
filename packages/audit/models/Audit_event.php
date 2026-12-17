<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The audit history: append only.
 *
 * The four write paths that would change or remove a recorded row throw, so a
 * caller that reaches for the model the way it reaches for any other one is
 * told no instead of quietly rewriting history. `purge_before()` is the single
 * exception and it is named as one.
 *
 * A raw statement through the connection is outside this model's reach; the
 * hash chain is what makes that visible afterwards.
 */
final class Audit_event extends MY_Model
{
	/** Every column a reader may see, in the order the export writes them. */
	public const FIELDS = 'id, occurred_at, user_id, actor_label, ip, user_agent, auth_method, action, entity_type, entity_id, result, data_before, data_after, context, prev_hash, hash';

	public const WRITE_REFUSED = 'Audit_event: the audit history is append-only — a recorded event cannot be modified or deleted.';

	public function __construct()
	{
		// No last_update column: the base model would stamp one that does not exist.
		$this->use_last_update = false;

		parent::__construct();
	}

	/** @throws RuntimeException Always: an audit row is never updated. */
	public function update(array $data, int|string|array $id): bool
	{
		throw new RuntimeException(self::WRITE_REFUSED);
	}

	/** @throws RuntimeException Always: an audit row is never updated. */
	public function update_where(array $data, array $where): bool
	{
		throw new RuntimeException(self::WRITE_REFUSED);
	}

	/** @throws RuntimeException Always: an audit row is never deleted. */
	public function delete(int|string $id): bool
	{
		throw new RuntimeException(self::WRITE_REFUSED);
	}

	/** @throws RuntimeException Always: an audit row is never deleted. */
	public function delete_where(array $where): bool
	{
		throw new RuntimeException(self::WRITE_REFUSED);
	}

	/**
	 * One page of the history, newest first.
	 *
	 * @param array<string, mixed> $filters Only the keys conditions() understands.
	 * @return ?array Rows, or null when the query failed.
	 */
	public function search(array $filters, int $limit, int $offset): ?array
	{
		return $this->get_all(
			fields: self::FIELDS,
			where: $this->conditions($filters),
			limit: [$limit, $offset],
			order_by: 'occurred_at DESC, id DESC',
		);
	}

	/** How many rows the same filters match. @return ?int Null when the query failed. */
	public function count_search(array $filters): ?int
	{
		return $this->count_all($this->conditions($filters));
	}

	/** The whole filtered history for an export, in the same order the screen shows. @return ?array Null when the query failed. */
	public function export_rows(array $filters, int $limit): ?array
	{
		return $this->get_all(
			fields: self::FIELDS,
			where: $this->conditions($filters),
			limit: $limit,
			order_by: 'occurred_at DESC, id DESC',
		);
	}

	/** The hash of the newest sealed row, or null when nothing is sealed yet. */
	public function last_hash(): ?string
	{
		$rows = $this->get_all(
			fields: 'hash',
			where: ['hash !=' => null],
			limit: 1,
			order_by: 'id DESC',
		);

		if ($rows === null) {
			return null;
		}

		return $rows === [] ? null : (string) $rows[0]['hash'];
	}

	/**
	 * One ascending chunk of the history, for the chain verifier.
	 *
	 * @return ?array Rows, or null when the query failed.
	 */
	public function chunk_after(int $after_id, int $limit): ?array
	{
		return $this->get_all(
			fields: self::FIELDS,
			where: ['id >' => $after_id],
			limit: $limit,
			order_by: 'id ASC',
		);
	}

	/**
	 * The one deletion this model performs: rows recorded before $cutoff.
	 *
	 * @return ?int Rows removed by this call, or null when the query failed.
	 */
	public function purge_before(string $cutoff, int $chunk): ?int
	{
		if ($chunk < 1) {
			return null;
		}

		$rows = $this->get_all(
			fields: 'id',
			where: ['occurred_at <' => $cutoff],
			limit: $chunk,
			order_by: 'id ASC',
		);

		if ($rows === null) {
			return null;
		}

		if ($rows === []) {
			return 0;
		}

		$ids = array_map(intval(...), array_column($rows, 'id'));

		if ($this->my_db->where_in('id', $ids)->delete($this->table_name) === false) {
			return null;
		}

		return count($ids);
	}

	/**
	 * The filter set as query-builder conditions. Only the keys named here are
	 * read, so a filter a caller invents cannot reach the SQL.
	 *
	 * @param array<string, mixed> $filters
	 * @return array<string, mixed>
	 */
	private function conditions(array $filters): array
	{
		$where = [];

		if (isset($filters['user_id'])) {
			$where['user_id'] = (int) $filters['user_id'];
		}

		if (isset($filters['action'])) {
			$where['action'] = (string) $filters['action'];
		}

		if (isset($filters['entity_type'])) {
			$where['entity_type'] = (string) $filters['entity_type'];
		}

		if (isset($filters['entity_id'])) {
			$where['entity_id'] = (string) $filters['entity_id'];
		}

		if (isset($filters['result'])) {
			$where['result'] = (string) $filters['result'];
		}

		if (isset($filters['from'])) {
			$where['occurred_at >='] = (string) $filters['from'];
		}

		if (isset($filters['to'])) {
			$where['occurred_at <='] = (string) $filters['to'];
		}

		return $where;
	}
}
