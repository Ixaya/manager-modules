<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Rows of `atenda_session`.
 *
 * The skeleton exposes one read the endpoint needs and nothing else: the v1
 * data model is the contract here, not the query surface.
 */
class Session extends MY_Model
{
	public function __construct()
	{
		$this->table_name = 'atenda_session';

		parent::__construct();
	}

	/**
	 * The tenant's rows the endpoint lists, newest or most relevant first.
	 *
	 * A session has no account of its own: its tenant is the account of its event,
	 * so the filter is the join, not a column that could disagree with atenda_event.
	 *
	 * @return ?array rows of atenda_session; null when the query failed
	 */
	public function list_for_api(int $account_id, int $limit = 50, int $offset = 0): ?array
	{
		$fields = [
			'atenda_session.id',
			'atenda_session.event_id',
			'atenda_session.room_id',
			'atenda_session.track_id',
			'atenda_session.slug',
			'atenda_session.title',
			'atenda_session.description',
			'atenda_session.starts_at',
			'atenda_session.ends_at',
			'atenda_session.capacity',
			'atenda_session.status',
			'atenda_session.is_public',
			'atenda_session.create_date',
			'atenda_session.last_update',
		];

		$rows = $this->get_all_join(
			$fields,
			['atenda_event.account_id' => $account_id],
			limit: [$limit, $offset],
			order_by: 'atenda_session.starts_at ASC',
			join_table: 'atenda_event',
			join_where: 'atenda_event.id = atenda_session.event_id',
			join_method: 'inner',
		);

		return is_array($rows) ? $rows : null;
	}

	/** How many rows the tenant holds. */
	public function total(int $account_id): int
	{
		return (int) $this->my_db
			->join('atenda_event', 'atenda_event.id = atenda_session.event_id')
			->where('atenda_event.account_id', $account_id)
			->count_all_results($this->table_name);
	}
}
