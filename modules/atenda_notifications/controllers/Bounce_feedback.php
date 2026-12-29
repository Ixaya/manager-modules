<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The relay's asynchronous verdicts arrive here: a hard bounce, a soft bounce or
 * a spam complaint for a message this module sent.
 *
 * It answers to a shared token in `X-Atenda-Token`, never to an API key: the
 * caller is the provider's notification service, not a user.
 */
class Bounce_feedback extends APP_Site_Controller
{
	public function __construct()
	{
		parent::__construct();

		$this->load->model('atenda_notifications/email_message');
		$this->load->model('atenda_notifications/email_log');
		$this->load->model('atenda_notifications/email_suppression');
	}

	public function index()
	{
		if ($this->input->method(true) !== 'POST') {
			$this->respond(405, ['status' => 0, 'message' => 'POST only']);

			return;
		}

		$expected = (string) (mgr_env('ATENDA_BOUNCE_TOKEN', null) ?? '');
		$given = (string) ($this->input->get_request_header('X-Atenda-Token') ?? '');
		if ($expected === '' || hash_equals($expected, $given) === false) {
			log_message('error', 'atenda_notifications: bounce feedback refused, bad or missing token from ' . $this->input->ip_address());

			$this->respond(403, ['status' => 0, 'message' => 'forbidden']);

			return;
		}

		$notification = $this->notification();
		if ($notification === null) {
			$this->respond(400, ['status' => 0, 'message' => 'unreadable notification']);

			return;
		}

		$type = (string) ($notification['notificationType'] ?? $notification['eventType'] ?? '');
		if ($type !== 'Bounce' && $type !== 'Complaint') {
			$this->respond(202, ['status' => 1, 'handled' => false, 'type' => $type]);

			return;
		}

		$this->respond(200, ['status' => 1] + $this->record($notification, $type));
	}

	/**
	 * The SES notification, unwrapped from the SNS envelope when there is one.
	 *
	 * @return array<string, mixed>|null
	 */
	private function notification(): ?array
	{
		$raw = (string) $this->input->raw_input_stream;
		$body = json_decode($raw === '' ? '{}' : $raw, true);
		if (!is_array($body)) {
			return null;
		}

		if (($body['Type'] ?? '') === 'Notification' && isset($body['Message'])) {
			$inner = json_decode((string) $body['Message'], true);

			return is_array($inner) ? $inner : null;
		}

		return $body;
	}

	/**
	 * @param array<string, mixed> $notification
	 * @return array<string, int>
	 */
	private function record(array $notification, string $type): array
	{
		$message_id = (string) ($notification['mail']['messageId'] ?? '');
		$recipients = $notification['bounce']['bouncedRecipients']
			?? $notification['complaint']['complainedRecipients']
			?? [];

		$recorded = 0;
		$suppressed = 0;
		foreach ((array) $recipients as $recipient) {
			$email = strtolower((string) ($recipient['emailAddress'] ?? ''));
			if ($email === '') {
				continue;
			}

			$row = $this->find_message($message_id, $email, $notification);
			if ($row === null) {
				log_message('error', "atenda_notifications: {$type} for {$email} names message '{$message_id}', which is not in the queue.");

				continue;
			}

			$permanent = $type === 'Complaint'
				|| in_array((string) ($notification['bounce']['bounceType'] ?? ''), ['Permanent'], true);

			$this->email_message->finish((int) $row['id'], [
				'status'     => $permanent === true ? 'bounced' : 'failed',
				'last_error' => substr($type . ' ' . (string) ($recipient['status'] ?? $recipient['action'] ?? ''), 0, 255),
			]);
			$this->email_log->record(
				(int) $row['id'],
				$permanent === true ? 'bounce_hard' : 'bounce_soft',
				'provider notification: ' . substr(json_encode($recipient), 0, 500),
				(string) ($recipient['diagnosticCode'] ?? $recipient['status'] ?? ''),
			);
			$recorded++;

			if ($permanent === true) {
				$this->email_suppression->suppress(
					(int) $row['account_id'],
					$email,
					$type === 'Complaint' ? 'complaint' : 'hard_bounce',
					'provider',
				);
				$suppressed++;
			}
		}

		return ['recorded' => $recorded, 'suppressed' => $suppressed];
	}

	/** The queue row this notification names, by provider id and then by address. */
	private function find_message(string $message_id, string $email, array $notification = []): ?array
	{
		foreach ([$message_id, (string) ($notification['mail']['commonHeaders']['messageId'] ?? '')] as $candidate) {
			if ($candidate === '') {
				continue;
			}
			$row = $this->email_message->get_where(['provider_message_id' => $candidate]);
			if ($row !== null) {
				return $row;
			}
		}

		$rows = $this->email_message->get_all(
			fields: 'id, account_id, recipient_email, status',
			where: ['recipient_email' => $email],
			limit: 20,
			order_by: 'id DESC',
		);

		return is_array($rows) && $rows !== [] ? $rows[0] : null;
	}

	/** @param array<string, mixed> $body */
	private function respond(int $code, array $body): void
	{
		$this->output
			->set_status_header($code)
			->set_content_type('application/json', 'utf-8')
			->set_output(json_encode($body));
	}
}
