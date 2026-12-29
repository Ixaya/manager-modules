<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * One message, out through the platform SMTP relay.
 *
 * The relay is platform-wide (its credentials come from the environment); the
 * sender is the tenant's, so whatever leaves here carries the tenant's domain
 * in From and not a default of ours.
 */
class Atenda_mailer
{
	/** @var array<string, mixed>|null SMTP settings, read once per request */
	private ?array $settings = null;

	/**
	 * Sends one message.
	 *
	 * @param array{
	 *   from_email: string, from_name?: ?string, reply_to?: ?string,
	 *   to_email: string, to_name?: ?string, subject: string,
	 *   html: string, text?: ?string, headers?: array<string, string>,
	 *   attachments?: list<array{path: string, name: string, inline: bool}>
	 * } $message
	 * @return array{ok: bool, message_id: ?string, error: ?string, permanent: bool}
	 */
	public function send(array $message): array
	{
		$config = $this->settings();

		$unreachable = $this->relay_problem($config);
		if ($unreachable !== null) {
			log_message('error', 'Atenda_mailer: the relay is unreachable: ' . $unreachable);

			return ['ok' => false, 'message_id' => null, 'error' => $unreachable, 'permanent' => false];
		}

		$CI = &get_instance();
		$CI->load->library('email');
		$CI->email->clear(true);
		$CI->email->initialize($config);

		$CI->email->from($message['from_email'], (string) ($message['from_name'] ?? ''));
		$CI->email->to($message['to_email'], (string) ($message['to_name'] ?? ''));
		if (!empty($message['reply_to'])) {
			$CI->email->reply_to($message['reply_to']);
		}
		$CI->email->subject($message['subject']);
		$html = $message['html'];
		foreach ($message['attachments'] ?? [] as $attachment) {
			if ($attachment['inline'] === true) {
				// CI treats a non-empty mime as the content itself, and only sets the
				// Content-ID through attachment_cid(), so the body's cid: has to be
				// rewritten to the id it returns.
				$CI->email->attach($attachment['path'], 'inline', $attachment['name']);
				$cid = $CI->email->attachment_cid($attachment['path']);
				if (is_string($cid) && $cid !== '') {
					$html = str_replace('cid:' . $attachment['name'], 'cid:' . $cid, $html);
				}
				continue;
			}
			$CI->email->attach($attachment['path'], 'attachment', $attachment['name']);
		}
		$CI->email->message($html);
		if (!empty($message['text'])) {
			$CI->email->set_alt_message($message['text']);
		}
		foreach ($message['headers'] ?? [] as $header => $value) {
			$CI->email->set_header($header, $value);
		}

		$sent = $CI->email->send(false);
		$debug = (string) $CI->email->print_debugger(['headers']);
		if ($sent === true) {
			return [
				'ok'        => true,
				'message_id' => $this->message_id_from($debug),
				'error'     => null,
				'permanent' => false,
			];
		}

		$error = $this->last_error($debug);
		log_message('error', 'Atenda_mailer: send to ' . $message['to_email'] . ' failed: ' . $error);

		return [
			'ok'        => false,
			'message_id' => null,
			'error'     => $error,
			'permanent' => $this->is_permanent($debug),
		];
	}

	/**
	 * The SMTP settings this install sends with.
	 *
	 * @return array<string, mixed>
	 * @throws RuntimeException when the relay is not configured
	 */
	public function settings(): array
	{
		if ($this->settings !== null) {
			return $this->settings;
		}

		$host = (string) (mgr_env('ATENDA_MAIL_SMTP_HOST', null) ?? mgr_env('LIB_MAIL_CF_DEFAULT_SMTP_HOST', null) ?? '');
		$user = (string) (mgr_env('ATENDA_MAIL_SMTP_USER', null) ?? mgr_env('LIB_MAIL_CF_DEFAULT_SMTP_USER', null) ?? '');
		$pass = (string) (mgr_env('ATENDA_MAIL_SMTP_PASS', null) ?? mgr_env('LIB_MAIL_CF_DEFAULT_SMTP_PASS', null) ?? '');
		if ($host === '' || $user === '' || $pass === '') {
			throw new RuntimeException('Atenda_mailer: the SMTP relay is not configured (ATENDA_MAIL_SMTP_*).');
		}

		$this->settings = [
			'protocol'    => 'smtp',
			'smtp_host'   => $host,
			'smtp_port'   => (int) (mgr_env_int('ATENDA_MAIL_SMTP_PORT', null) ?? mgr_env_int('LIB_MAIL_CF_DEFAULT_SMTP_PORT', 587) ?? 587),
			'smtp_crypto' => (string) (mgr_env('ATENDA_MAIL_SMTP_CRYPTO', null) ?? mgr_env('LIB_MAIL_CF_DEFAULT_SMTP_CRYPTO', 'tls') ?? 'tls'),
			'smtp_user'   => $user,
			'smtp_pass'   => $pass,
			'smtp_timeout' => 20,
			'mailtype'    => 'html',
			'charset'     => 'utf-8',
			'newline'     => "\r\n",
			'crlf'        => "\r\n",
			'wordwrap'    => true,
			'validate'    => false,
			'priority'    => 3,
		];

		return $this->settings;
	}

	/**
	 * Whether the relay answers at all, before the framework's mailer opens it.
	 *
	 * `CI_Email` raises a PHP warning when the socket fails, and the framework
	 * turns that warning into the error page — which would kill the queue
	 * worker instead of costing one attempt.
	 */
	private function relay_problem(array $config): ?string
	{
		$host = (string) ($config['smtp_host'] ?? '');
		$port = (int) ($config['smtp_port'] ?? 0);
		$socket = @stream_socket_client(
			'tcp://' . $host . ':' . $port,
			$error_number,
			$error_message,
			8,
		);
		if ($socket === false) {
			return 'relay ' . $host . ':' . $port . ' unreachable (' . (string) $error_message . ')';
		}
		fclose($socket);

		return null;
	}

	/**
	 * The id the relay assigned, when it echoed one: SES answers the final
	 * `DATA` with `250 Ok <id>`, and that same id comes back in its bounce
	 * notifications — which is what makes a bounce attributable to a message.
	 * Falls back to the message's own Message-ID header.
	 */
	private function message_id_from(string $debug): ?string
	{
		if (preg_match('/\b250\s+Ok\s+([0-9A-Za-z][0-9A-Za-z\-]{15,})/', $debug, $matches) === 1) {
			return trim($matches[1]);
		}
		if (preg_match('/Message-ID:\s*<?([^>\r\n]+)>?/i', $debug, $matches) === 1) {
			return trim($matches[1]);
		}

		return null;
	}

	/** The last line that carries a numeric SMTP code, else the first non-empty line. */
	private function last_error(string $debug): string
	{
		$lines = array_filter(array_map('trim', preg_split('/\R/', $debug) ?: []));
		$coded = null;
		foreach ($lines as $line) {
			if (preg_match('/\b[245]\d\d\b/', $line) === 1) {
				$coded = $line;
			}
		}
		$error = $coded ?? (string) (reset($lines) ?: 'send failed');

		return substr($error, 0, 255);
	}

	/**
	 * A 5xx answered by the relay is a permanent refusal (unknown recipient,
	 * unverified domain); a 4xx or a transport failure may clear on retry.
	 */
	private function is_permanent(string $debug): bool
	{
		$temporary = false;
		foreach (preg_split('/\R/', $debug) ?: [] as $line) {
			if (preg_match('/\b4\d\d\b/', $line) === 1) {
				$temporary = true;
			}
		}

		return preg_match('/\b5\d\d\b/', $debug) === 1 && $temporary === false;
	}
}
