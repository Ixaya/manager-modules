<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Rows of `atenda_membership_level`.
 *
 * The skeleton exposes one read the endpoint needs and nothing else: the v1
 * data model is the contract here, not the query surface.
 */
class Membership_level extends MY_Model
{
	public function __construct()
	{
		$this->table_name = 'atenda_membership_level';

		parent::__construct();
	}

	/**
	 * The rows the endpoint lists, newest or most relevant first.
	 *
	 * @return ?array rows of atenda_membership_level; null when the query failed
	 */
	public function list_for_api(int $limit = 50): ?array
	{
		$rows = $this->get_all(null, order_by: 'rank DESC', limit: $limit);

		return is_array($rows) ? $rows : null;
	}

	/** How many rows the table holds. */
	public function total(): int
	{
		return (int) $this->count_all();
	}
}
