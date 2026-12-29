<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * What the pipeline delivered, what it could not deliver, and who must not be
 * written to — the operator's query surface for email.
 *
 *   GET  /atenda_notifications/api/emails            the queue, newest first
 *   GET  /atenda_notifications/api/emails/bounces    hard bounces and opt-outs
 *   GET  /atenda_notifications/api/emails/senders    sender identities and their DNS verdict
 *   POST /atenda_notifications/api/emails/queue      queue one email (admin)
 */
class Emails extends APP_Rest_Controller
{
	public function __construct()
	{
		$this->group_methods['*']['level'] = LEVEL_MEMBER;
		$this->group_methods['queue']['level'] = LEVEL_ADMIN;

		parent::__construct();

		$this->load->model('atenda_notifications/email_message');
		$this->load->model('atenda_notifications/email_suppression');
		$this->load->model('atenda_notifications/email_log');
		$this->load->model('atenda_notifications/email_sender');
	}

	public function index_get()
	{
		$status = $this->get('status');
		$limit = min(max((int) ($this->get('limit') ?? 50), 1), 200);

		$rows = $status === null
			? $this->email_message->get_all(null, [], $limit, 'id DESC')
			: $this->email_message->get_all(null, ['status' => (string) $status], $limit, 'id DESC');

		if ($rows === null) {
			$this->response(['status' => 0, 'message' => 'query failed'], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);

			return;
		}

		$this->response([
			'status'   => 1,
			'module'   => 'atenda_notifications',
			'resource' => 'emails',
			'total'    => count($rows),
			'data'     => array_map([$this, 'public_message'], $rows),
		], REST_Controller::HTTP_OK);
	}

	public function bounces_get()
	{
		$limit = min(max((int) ($this->get('limit') ?? 50), 1), 200);
		$suppressions = $this->email_suppression->list_for_api($limit);
		$trail = $this->email_log->list_for_api('bounce_hard', $limit);

		if ($suppressions === null || $trail === null) {
			$this->response(['status' => 0, 'message' => 'query failed'], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);

			return;
		}

		$this->response([
			'status'      => 1,
			'module'      => 'atenda_notifications',
			'resource'    => 'bounces',
			'suppressed'  => $suppressions,
			'hard_bounce' => $trail,
		], REST_Controller::HTTP_OK);
	}

	public function senders_get()
	{
		$rows = $this->email_sender->list_for_api(100);
		if ($rows === null) {
			$this->response(['status' => 0, 'message' => 'query failed'], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);

			return;
		}

		$this->response([
			'status'   => 1,
			'module'   => 'atenda_notifications',
			'resource' => 'senders',
			'total'    => count($rows),
			'data'     => $rows,
		], REST_Controller::HTTP_OK);
	}

	/**
	 * Queues one email. The body names the attendee and the facts; the module
	 * owns the template, the sender identity and the idempotency key.
	 */
	public function queue_post()
	{
		$payload = $this->post('payload');
		if (is_string($payload)) {
			$decoded = json_decode($payload, true);
			$payload = is_array($decoded) ? $decoded : [];
		}

		$required = ['account_id', 'person_id', 'kind', 'recipient_email'];
		foreach ($required as $field) {
			if ($this->post($field) === null) {
				$this->response(['status' => 0, 'message' => 'missing field: ' . $field], REST_Controller::HTTP_BAD_REQUEST);

				return;
			}
		}

		$this->load->library('atenda_notifications/email_queue');

		try {
			$result = $this->email_queue->enqueue([
				'account_id'      => (int) $this->post('account_id'),
				'person_id'       => (int) $this->post('person_id'),
				'event_id'        => (int) ($this->post('event_id') ?? 0),
				'kind'            => (string) $this->post('kind'),
				'recipient_email' => (string) $this->post('recipient_email'),
				'recipient_name'  => $this->post('recipient_name') === null ? null : (string) $this->post('recipient_name'),
				'context'         => $this->post('context') === null ? null : (string) $this->post('context'),
				'payload'         => is_array($payload) ? $payload : [],
			]);
		} catch (RuntimeException $exception) {
			log_message('error', 'atenda_notifications: queue request failed: ' . $exception->getMessage());
			$this->response(['status' => 0, 'message' => $exception->getMessage()], REST_Controller::HTTP_CONFLICT);

			return;
		}

		$code = $result['duplicate'] === true || $result['skipped'] !== null
			? REST_Controller::HTTP_OK
			: REST_Controller::HTTP_CREATED;

		$this->response([
			'status'    => 1,
			'module'    => 'atenda_notifications',
			'resource'  => 'emails',
			'id'        => $result['id'],
			'duplicate' => $result['duplicate'],
			'skipped'   => $result['skipped'],
		], $code);
	}

	/**
	 * A queue row as the API shows it: no rendered body, no signing material.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function public_message(array $row): array
	{
		return [
			'id'                  => $row['id'],
			'account_id'          => $row['account_id'],
			'person_id'           => $row['person_id'],
			'event_id'            => $row['event_id'],
			'kind'                => $row['kind'],
			'is_essential'        => (int) $row['is_essential'],
			'recipient_email'     => $row['recipient_email'],
			'from_email'          => $row['from_email'],
			'subject'             => $row['subject'],
			'status'              => $row['status'],
			'attempts'            => (int) $row['attempts'],
			'next_attempt_at'     => $row['next_attempt_at'],
			'last_error'          => $row['last_error'],
			'provider_message_id' => $row['provider_message_id'],
			'sent_at'             => $row['sent_at'],
			'create_date'         => $row['create_date'],
		];
	}
}
