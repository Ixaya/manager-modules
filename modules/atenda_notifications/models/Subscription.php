<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Rows of `atenda_notification_subscription`: a person's opt-out per topic.
 */
class Subscription extends MY_Model
{
	public function __construct()
	{
		$this->table_name = 'atenda_notification_subscription';

		parent::__construct();
	}

	/** True when this person asked not to receive non-essential email. */
	public function is_unsubscribed(int $person_id): bool
	{
		$rows = $this->get_all(
			fields: 'id, status',
			where: ['person_id' => $person_id, 'series_id' => 0, 'topic' => 'all', 'channel' => 'email'],
		);

		return is_array($rows) && $rows !== [] && (string) $rows[0]['status'] === 'unsubscribed';
	}

	/** Records the opt-out; a repeated click changes nothing. */
	public function unsubscribe(int $person_id): bool
	{
		$where = ['person_id' => $person_id, 'series_id' => 0, 'topic' => 'all', 'channel' => 'email'];
		$existing = $this->get_where($where);
		$now = date('Y-m-d H:i:s');

		if ($existing !== null) {
			return $this->update(['status' => 'unsubscribed', 'last_update' => $now], (int) $existing['id']) !== false;
		}

		$inserted = $this->insert($where + ['status' => 'unsubscribed', 'create_date' => $now]);

		if ($inserted === false) {
			log_message('error', "Subscription: could not record the opt-out for person {$person_id}.");

			return false;
		}

		return true;
	}
}
