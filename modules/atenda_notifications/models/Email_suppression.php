<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Rows of `atenda_email_suppression`: addresses this tenant must not write to.
 */
class Email_suppression extends MY_Model
{
	public function __construct()
	{
		$this->table_name = 'atenda_email_suppression';

		parent::__construct();
	}

	/** The suppression for this tenant and address, if one exists. */
	public function find(int $account_id, string $email): ?array
	{
		return $this->get_where(['account_id' => $account_id, 'email' => strtolower($email)]);
	}

	/**
	 * Adds the address to the tenant's suppression list; an existing entry keeps
	 * its reason and is only re-stamped.
	 */
	public function suppress(int $account_id, string $email, string $reason, string $source): bool
	{
		$email = strtolower(trim($email));
		if ($email === '') {
			return false;
		}

		$existing = $this->find($account_id, $email);
		if ($existing !== null) {
			return $this->update([
				'last_update' => date('Y-m-d H:i:s'),
			], (int) $existing['id']) !== false;
		}

		$inserted = $this->insert([
			'account_id'  => $account_id,
			'email'       => $email,
			'reason'      => $reason,
			'source'      => $source,
			'create_date' => date('Y-m-d H:i:s'),
		]);

		if ($inserted === false) {
			log_message('error', "Email_suppression: could not suppress {$email} (reason {$reason}).");

			return false;
		}

		return true;
	}

	/** @return list<array<string, mixed>>|null */
	public function list_for_api(int $limit): ?array
	{
		$rows = $this->get_all(
			fields: 'id, account_id, email, reason, source, create_date',
			limit: $limit,
			order_by: 'id DESC',
		);

		return is_array($rows) ? $rows : null;
	}
}
