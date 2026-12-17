<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Rows of `saml_assertion_replay`: assertion IDs already accepted, with the
 * moment they stop being replayable.
 */
class Saml_assertion_replay extends MY_Model
{
	public function __construct()
	{
		$this->table_name = 'saml_assertion_replay';
		parent::__construct();
	}

	/** The row holding this hash, or null. */
	public function get_by_hash(string $hash): ?array
	{
		$row = $this->get_where(['assertion_id_hash' => $hash]);

		return is_array($row) ? $row : null;
	}

	/** Deletes every row that expired before $now; returns how many went. */
	public function delete_expired(int $now): int
	{
		$rows  = $this->get_all(fields: 'id', where: ['expires_at <' => $now]) ?? [];
		$count = 0;

		foreach ($rows as $row) {
			$count += $this->delete((int) $row['id']) ? 1 : 0;
		}

		return $count;
	}

	/**
	 * Drops the oldest rows beyond $keep, so a chatty IdP cannot grow the store
	 * without bound.
	 */
	public function trim_to(int $keep): int
	{
		$keep  = max(1, $keep);
		$total = (int) $this->count_all();

		if ($total <= $keep) {
			return 0;
		}

		$rows  = $this->get_all(fields: 'id', limit: $total - $keep, order_by: 'id ASC') ?? [];
		$count = 0;

		foreach ($rows as $row) {
			$count += $this->delete((int) $row['id']) ? 1 : 0;
		}

		return $count;
	}
}
