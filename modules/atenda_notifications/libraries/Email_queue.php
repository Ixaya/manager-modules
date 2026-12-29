<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The outbound email queue: enqueue once per (event, recipient, purpose), send
 * with retries, and record what happened.
 *
 * Idempotency is the unique `idempotency_key`: a caller that re-sends the same
 * event gets `duplicate: true` and no second row, so a retried request, a cron
 * that fired twice or a double click cannot mail the attendee twice.
 */
class Email_queue
{
	/** Seconds before the next attempt, indexed by the attempt that just failed. */
	private const BACKOFF = [60, 300, 900];

	/** A `sending` row untouched for this long is a dead worker's, and is taken again. */
	private const STALE_MINUTES = 10;

	/** @var CI_Controller */
	private $CI;

	public function __construct()
	{
		$this->CI = &get_instance();
		$this->CI->load->model('atenda_notifications/email_message');
		$this->CI->load->model('atenda_notifications/email_sender');
		$this->CI->load->model('atenda_notifications/email_suppression');
		$this->CI->load->model('atenda_notifications/email_log');
		$this->CI->load->model('atenda_notifications/subscription');
		$this->CI->load->library('atenda_notifications/email_composer');
		$this->CI->load->library('atenda_notifications/atenda_mailer');
		$this->CI->load->library('atenda_notifications/atenda_qr');
	}

	/**
	 * Queues one email, unless that email already exists or must not be sent.
	 *
	 * @param array{
	 *   account_id: int, person_id: int, event_id?: int, kind: string,
	 *   recipient_email: string, recipient_name?: ?string,
	 *   payload?: array<string, mixed>, notification_id?: int, context?: ?string
	 * } $request
	 * @return array{id: ?int, duplicate: bool, skipped: ?string}
	 * @throws RuntimeException when the tenant has no sender identity
	 */
	public function enqueue(array $request): array
	{
		$kind = (string) $request['kind'];
		if (!in_array($kind, Email_composer::KINDS, true)) {
			throw new InvalidArgumentException("Email_queue: unknown kind '{$kind}'.");
		}

		$account_id = (int) $request['account_id'];
		$person_id  = (int) $request['person_id'];
		$event_id   = (int) ($request['event_id'] ?? 0);
		$email      = strtolower(trim((string) $request['recipient_email']));
		$essential  = in_array($kind, Email_composer::ESSENTIAL, true);

		$sender = $this->CI->email_sender->for_account($account_id);
		if ($sender === null) {
			throw new RuntimeException("Email_queue: tenant {$account_id} has no sender identity configured.");
		}

		if ($essential === false && $this->CI->subscription->is_unsubscribed($person_id)) {
			return ['id' => null, 'duplicate' => false, 'skipped' => 'unsubscribed'];
		}

		// An opt-out silences optional mail, never the boleto itself: a hard
		// bounce silences the address for everything, because nothing can arrive.
		$suppression = $this->CI->email_suppression->find($account_id, $email);
		if ($suppression !== null
			&& ($essential === false || (string) $suppression['reason'] !== 'unsubscribe')) {
			return ['id' => null, 'duplicate' => false, 'skipped' => 'suppressed'];
		}

		$context = (string) ($request['context'] ?? '');
		$key = hash('sha256', implode('|', [$account_id, $person_id, $event_id, $kind, $context]));

		$existing = $this->CI->email_message->find_by_key($key);
		if ($existing !== null) {
			return ['id' => (int) $existing['id'], 'duplicate' => true, 'skipped' => null];
		}

		$payload = (array) ($request['payload'] ?? []);
		$payload['unsubscribe_url'] = $payload['unsubscribe_url']
			?? $this->unsubscribe_url($account_id, $person_id);
		$composed = $this->CI->email_composer->compose($kind, $payload);

		$now = date('Y-m-d H:i:s');
		$id = $this->CI->email_message->insert([
			'account_id'       => $account_id,
			'person_id'        => $person_id,
			'event_id'         => $event_id,
			'notification_id'  => (int) ($request['notification_id'] ?? 0),
			'kind'             => $kind,
			'is_essential'     => $essential === true ? 1 : 0,
			'recipient_email'  => $email,
			'recipient_name'   => $request['recipient_name'] ?? null,
			'from_email'       => (string) $sender['from_email'],
			'from_name'        => (string) $sender['from_name'],
			'reply_to'         => $sender['reply_to'],
			'subject'          => mb_substr($composed['subject'], 0, 255),
			'body_html'        => $composed['html'],
			'body_text'        => $composed['text'],
			'context'          => $context === '' ? null : $context,
			'qr_payload'       => $composed['qr_payload'],
			'idempotency_key'  => $key,
			'status'           => 'queued',
			'attempts'         => 0,
			'max_attempts'     => 3,
			'next_attempt_at'  => $now,
			'create_date'      => $now,
		]);

		if ($id === false) {
			// A racing caller inserted the same key between the lookup and here.
			$raced = $this->CI->email_message->find_by_key($key);
			if ($raced !== null) {
				return ['id' => (int) $raced['id'], 'duplicate' => true, 'skipped' => null];
			}

			log_message('error', 'Email_queue: could not queue an email for ' . $email . ' (' . $kind . ').');

			throw new RuntimeException('Email_queue: the message could not be queued.');
		}

		return ['id' => (int) $id, 'duplicate' => false, 'skipped' => null];
	}

	/**
	 * Sends what is due, one attempt per message.
	 *
	 * @return array{claimed: int, sent: int, failed: int, bounced: int}
	 */
	public function work(int $limit = 20): array
	{
		$result = ['claimed' => 0, 'sent' => 0, 'failed' => 0, 'bounced' => 0];
		$now = date('Y-m-d H:i:s');
		$stale_before = date('Y-m-d H:i:s', time() - self::STALE_MINUTES * 60);
		$due = $this->CI->email_message->due($limit, $now, $stale_before);
		if ($due === null) {
			throw new RuntimeException('Email_queue: the queue could not be read.');
		}

		foreach ($due as $row) {
			$id = (int) $row['id'];
			$attempts = (int) $row['attempts'];
			if ($this->CI->email_message->claim($id, $attempts) === false) {
				continue;
			}
			$result['claimed']++;

			$message = $this->CI->email_message->get($id);
			if ($message === null) {
				continue;
			}

			$this->CI->email_log->record($id, 'attempt', 'attempt ' . ($attempts + 1) . ' of ' . (int) $message['max_attempts']);
			try {
				$outcome = $this->deliver($message);
			} catch (Throwable $exception) {
				// A broken relay must cost one attempt, not the whole batch: the
				// message stays retryable instead of dying in `sending`.
				log_message('error', 'Email_queue: message ' . $id . ' could not be sent: ' . $exception->getMessage());
				$outcome = ['ok' => false, 'message_id' => null, 'error' => substr($exception->getMessage(), 0, 255), 'permanent' => false];
			}
			if ($outcome['ok'] === true) {
				$this->CI->email_message->finish($id, [
					'status'              => 'sent',
					'sent_at'             => date('Y-m-d H:i:s'),
					'provider_message_id' => $outcome['message_id'],
					'last_error'          => null,
				]);
				$this->CI->email_log->record($id, 'sent', 'accepted by the relay', $outcome['message_id']);
				$result['sent']++;
				continue;
			}

			$this->handle_failure($message, $outcome, $result);
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $message
	 * @return array{ok: bool, message_id: ?string, error: ?string, permanent: bool}
	 */
	private function deliver(array $message): array
	{
		$attachments = [];
		$qr_file = null;
		if (!empty($message['qr_payload'])) {
			$directory = sys_get_temp_dir() . '/atenda_qr_' . bin2hex(random_bytes(6));
			if (mkdir($directory, 0700) === false) {
				return ['ok' => false, 'message_id' => null, 'error' => 'could not create the QR directory', 'permanent' => false];
			}
			$qr_file = $directory . '/ticket-qr.png';
			file_put_contents($qr_file, Atenda_qr::png((string) $message['qr_payload'], 8, 4));
			$attachments[] = ['path' => $qr_file, 'name' => 'ticket-qr.png', 'inline' => true];
		}

		$headers = [];
		if ((int) $message['is_essential'] === 0) {
			$headers['List-Unsubscribe'] = '<' . $this->unsubscribe_url((int) $message['account_id'], (int) $message['person_id']) . '>';
		}

		$outcome = $this->CI->atenda_mailer->send([
			'from_email'  => (string) $message['from_email'],
			'from_name'   => (string) $message['from_name'],
			'reply_to'    => $message['reply_to'],
			'to_email'    => (string) $message['recipient_email'],
			'to_name'     => (string) ($message['recipient_name'] ?? ''),
			'subject'     => (string) $message['subject'],
			'html'        => (string) $message['body_html'],
			'text'        => (string) ($message['body_text'] ?? ''),
			'headers'     => $headers,
			'attachments' => $attachments,
		]);

		if ($qr_file !== null && is_file($qr_file)) {
			unlink($qr_file);
			@rmdir(dirname($qr_file));
		}

		return $outcome;
	}

	/**
	 * Schedules a retry, or closes the message and, on a hard bounce, silences
	 * the address for this tenant.
	 *
	 * @param array<string, mixed>                      $message
	 * @param array{ok: bool, error: ?string, permanent: bool} $outcome
	 * @param array{claimed: int, sent: int, failed: int, bounced: int} $result
	 */
	private function handle_failure(array $message, array $outcome, array &$result): void
	{
		$id = (int) $message['id'];
		$attempts = (int) $message['attempts'] + 1;
		$error = (string) ($outcome['error'] ?? 'send failed');

		if ($outcome['permanent'] === true) {
			$this->CI->email_message->finish($id, ['status' => 'bounced', 'last_error' => $error]);
			$this->CI->email_log->record($id, 'bounce_hard', 'the relay refused the address', $error);
			$this->CI->email_suppression->suppress((int) $message['account_id'], (string) $message['recipient_email'], 'hard_bounce', 'smtp');
			$result['bounced']++;

			return;
		}

		if ($attempts < (int) $message['max_attempts']) {
			$delay = self::BACKOFF[min($attempts - 1, count(self::BACKOFF) - 1)];
			$this->CI->email_message->finish($id, [
				'status'          => 'failed',
				'last_error'      => $error,
				'next_attempt_at' => date('Y-m-d H:i:s', time() + $delay),
			]);
			$this->CI->email_log->record($id, 'retry', "retry in {$delay}s", $error);
			$result['failed']++;

			return;
		}

		$this->CI->email_message->finish($id, ['status' => 'failed', 'last_error' => $error]);
		$this->CI->email_log->record($id, 'failed', 'gave up after ' . $attempts . ' attempts', $error);
		$result['failed']++;
	}

	/** The signed link that lets a person stop non-essential email. */
	public function unsubscribe_url(int $account_id, int $person_id): string
	{
		$base = (string) (mgr_env('ATENDA_PUBLIC_URL', null) ?? $this->CI->config->item('base_url') ?? '');

		return rtrim($base, '/') . '/atenda_notifications/unsubscribe/index?token=' . rawurlencode($this->token($account_id, $person_id));
	}

	/** An HMAC over the person and the tenant: no table, no expiry, no guessing. */
	public function token(int $account_id, int $person_id): string
	{
		$payload = $account_id . '|' . $person_id;
		$signature = substr(hash_hmac('sha256', $payload, $this->secret(), true), 0, 16);

		return rtrim(strtr(base64_encode($payload . '|' . $signature), '+/', '-_'), '=');
	}

	/**
	 * Applies an opt-out link: records the subscription and the suppression entry.
	 *
	 * @return array{ok: bool, account_id?: int, person_id?: int}
	 */
	public function apply_unsubscribe(string $token): array
	{
		$payload = $this->decode_token($token);
		if ($payload === null) {
			return ['ok' => false];
		}

		[$account_id, $person_id] = $payload;
		$this->CI->subscription->unsubscribe($person_id);

		return ['ok' => true, 'account_id' => $account_id, 'person_id' => $person_id];
	}

	/**
	 * Which person a token names, without applying anything.
	 *
	 * @return array{0: int, 1: int}|null
	 */
	public function decode_token(string $token): ?array
	{
		$raw = base64_decode(strtr($token, '-_', '+/'), true);
		if ($raw === false || substr_count($raw, '|') !== 2) {
			return null;
		}

		[$account_id, $person_id, $signature] = explode('|', $raw);
		if ($account_id === '' || $person_id === '' || $signature === '') {
			return null;
		}

		$expected = substr(hash_hmac('sha256', $account_id . '|' . $person_id, $this->secret(), true), 0, 16);
		if (hash_equals($expected, $signature) === false) {
			return null;
		}

		return [(int) $account_id, (int) $person_id];
	}

	/** @throws RuntimeException when the install has no signing secret */
	private function secret(): string
	{
		$secret = (string) (mgr_env('ATENDA_EMAIL_SECRET', null) ?? mgr_env('CF_ENCRYPTION_KEY', null) ?? '');
		if ($secret === '') {
			throw new RuntimeException('Email_queue: ATENDA_EMAIL_SECRET (or CF_ENCRYPTION_KEY) must be set to sign opt-out links.');
		}

		return $secret;
	}
}
