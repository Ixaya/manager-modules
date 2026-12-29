<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Rows of `atenda_email_sender`: one sender identity per tenant.
 */
class Email_sender extends MY_Model
{
	public function __construct()
	{
		$this->table_name = 'atenda_email_sender';

		parent::__construct();
	}

	/** The tenant's sender, or null when it has none configured yet. */
	public function for_account(int $account_id): ?array
	{
		return $this->get_where(['account_id' => $account_id]);
	}

	/**
	 * Creates or updates the tenant's sender identity.
	 *
	 * @param array{domain: string, from_email: string, from_name: string, reply_to?: ?string} $data
	 */
	public function store(int $account_id, array $data): int
	{
		$existing = $this->for_account($account_id);
		$row = [
			'account_id'  => $account_id,
			'domain'      => strtolower($data['domain']),
			'from_email'  => strtolower($data['from_email']),
			'from_name'   => $data['from_name'],
			'reply_to'    => $data['reply_to'] ?? null,
			'create_date' => date('Y-m-d H:i:s'),
			'last_update' => date('Y-m-d H:i:s'),
		];

		if ($existing === null) {
			$id = $this->insert($row);

			return is_int($id) ? $id : 0;
		}

		$this->update($row, (int) $existing['id']);

		return (int) $existing['id'];
	}

	/** Records what the DNS check found for the tenant's domain. */
	public function record_check(int $id, bool $verified, string $report): bool
	{
		return $this->update([
			'is_verified'  => $verified === true ? 1 : 0,
			'checked_at'   => date('Y-m-d H:i:s'),
			'check_report' => $report,
			'last_update'  => date('Y-m-d H:i:s'),
		], $id) !== false;
	}

	/** @return list<array<string, mixed>>|null */
	public function list_for_api(int $limit): ?array
	{
		$rows = $this->get_all(fields: 'id, account_id, domain, from_email, from_name, is_verified, checked_at', limit: $limit);

		return is_array($rows) ? $rows : null;
	}
}
