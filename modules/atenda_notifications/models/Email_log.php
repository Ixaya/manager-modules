<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Rows of `atenda_email_log`: what happened to each message, append-only.
 */
class Email_log extends MY_Model
{
	/** Append-only: the table has no last_update column, by design. */
	protected bool $use_last_update = false;

	public function __construct()
	{
		$this->table_name = 'atenda_email_log';

		parent::__construct();
	}

	public function record(int $message_id, string $type, ?string $detail, ?string $response = null): void
	{
		$inserted = $this->insert([
			'message_id'  => $message_id,
			'type'        => $type,
			'detail'      => $detail,
			'response'    => $response === null ? null : substr($response, 0, 255),
			'create_date' => date('Y-m-d H:i:s'),
		]);

		if ($inserted === false) {
			log_message('error', "Email_log: could not record type {$type} for message {$message_id}.");
		}
	}

	/**
	 * The trail for the API, newest first, optionally only one kind of event.
	 *
	 * @return list<array<string, mixed>>|null
	 */
	public function list_for_api(?string $type, int $limit): ?array
	{
		$rows = $this->get_all(
			fields: 'id, message_id, type, detail, response, create_date',
			where: $type === null ? [] : ['type' => $type],
			limit: $limit,
			order_by: 'id DESC',
		);

		return is_array($rows) ? $rows : null;
	}
}
