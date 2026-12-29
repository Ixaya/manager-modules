<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Rows of `atenda_gateway`.
 *
 * The skeleton exposes one read the endpoint needs and nothing else: the v1
 * data model is the contract here, not the query surface.
 * Only the columns the API may return are selected: the credentials
 * ciphertext of a gateway never leaves the server.
 */
class Gateway extends MY_Model
{
	public function __construct()
	{
		$this->table_name = 'atenda_gateway';

		parent::__construct();
	}

	/**
	 * The rows the endpoint lists, newest or most relevant first.
	 *
	 * @return ?array rows of atenda_gateway; null when the query failed
	 */
	public function list_for_api(int $limit = 50): ?array
	{
		$rows = $this->get_all(['id', 'account_id', 'provider', 'mode', 'status', 'create_date', 'last_update'], order_by: 'provider ASC', limit: $limit);

		return is_array($rows) ? $rows : null;
	}

	/** How many rows the table holds. */
	public function total(): int
	{
		return (int) $this->count_all();
	}
}
