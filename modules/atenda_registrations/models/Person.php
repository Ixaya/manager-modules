<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Rows of `atenda_person`.
 *
 * The skeleton exposes one read the endpoint needs and nothing else: the v1
 * data model is the contract here, not the query surface.
 */
class Person extends MY_Model
{
	public function __construct()
	{
		$this->table_name = 'atenda_person';

		parent::__construct();
	}

	/**
	 * The tenant's rows the endpoint lists, newest or most relevant first.
	 *
	 * @return ?array rows of atenda_person; null when the query failed
	 */
	public function list_for_api(int $account_id, int $limit = 50, int $offset = 0): ?array
	{
		$rows = $this->get_all(null, ['account_id' => $account_id], order_by: 'last_name ASC, first_name ASC', limit: [$limit, $offset]);

		return is_array($rows) ? $rows : null;
	}

	/** How many rows the tenant holds. */
	public function total(int $account_id): int
	{
		return (int) $this->count_all(['account_id' => $account_id]);
	}
}
