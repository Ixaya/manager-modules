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
	 * The tenant's rows the endpoint lists, newest or most relevant first.
	 *
	 * @return ?array rows of atenda_membership_level; null when the query failed
	 */
	public function list_for_api(int $account_id, int $limit = 50, int $offset = 0): ?array
	{
		$rows = $this->get_all(null, ['account_id' => $account_id], order_by: 'rank DESC', limit: [$limit, $offset]);

		if (!is_array($rows))
		{
			return null;
		}

		// jsonb arrives as the database's text: the API hands it over as JSON, not as
		// a string that every client would have to decode again.
		foreach ($rows as $index => $row)
		{
			if (!is_string($row['benefits'] ?? null))
			{
				continue;
			}

			$decoded = json_decode($row['benefits'], true);
			$rows[$index]['benefits'] = json_last_error() === JSON_ERROR_NONE ? $decoded : null;
		}

		return $rows;
	}

	/** How many rows the tenant holds. */
	public function total(int $account_id): int
	{
		return (int) $this->count_all(['account_id' => $account_id]);
	}
}
