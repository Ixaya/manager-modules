<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Rows of `atenda_email_message`: the outbound queue.
 */
class Email_message extends MY_Model
{
	public function __construct()
	{
		$this->table_name = 'atenda_email_message';

		parent::__construct();
	}

	/** The message already queued under this idempotency key, if any. */
	public function find_by_key(string $idempotency_key): ?array
	{
		return $this->get_where(['idempotency_key' => $idempotency_key]);
	}

	/**
	 * Messages whose turn it is: queued or failed and due, plus a `sending` row
	 * whose worker died before finishing (older than $stale_before), which must
	 * not sit in flight forever.
	 *
	 * @return list<array<string, mixed>>|null
	 */
	public function due(int $limit, string $now, string $stale_before): ?array
	{
		$rows = $this->db
			->select('id, account_id, attempts, max_attempts, recipient_email, kind, idempotency_key, status')
			->from($this->table_name)
			->group_start()
			->group_start()
			->where_in('status', ['queued', 'failed'])
			->group_start()
			->where('next_attempt_at IS NULL', null, false)
			->or_where('next_attempt_at <=', $now)
			->group_end()
			->group_end()
			->or_group_start()
			->where('status', 'sending')
			->where('last_update <', $stale_before)
			->group_end()
			->group_end()
			->order_by('next_attempt_at', 'ASC')
			->order_by('id', 'ASC')
			->limit($limit)
			->get()
			->result_array();

		return is_array($rows) ? $rows : null;
	}

	/**
	 * Takes the message for this worker: the compare-and-set is on `attempts`, so
	 * of two workers that read the same row only one wins, and a stale `sending`
	 * row (an attempt count nobody bumped) can be taken again.
	 */
	public function claim(int $id, int $attempts): bool
	{
		$this->db
			->set('status', 'sending')
			->set('attempts', $attempts + 1)
			->where('id', $id)
			->where('attempts', $attempts)
			->where_in('status', ['queued', 'failed', 'sending'])
			->update($this->table_name);

		return $this->db->affected_rows() === 1;
	}

	/** @param array<string, mixed> $data */
	public function finish(int $id, array $data): bool
	{
		return $this->update($data, $id) !== false;
	}
}
