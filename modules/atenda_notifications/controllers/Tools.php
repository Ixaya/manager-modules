<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The operator's side of the queue: send what is due, queue the pre-event
 * reminders, and check that every tenant's sender domain really is authorised.
 *
 *   bin/cli_run.sh atenda_notifications/tools/work 20
 *   bin/cli_run.sh atenda_notifications/tools/reminders 24
 *   bin/cli_run.sh atenda_notifications/tools/check
 */
class Tools extends APP_Cli_Controller
{
	public function __construct()
	{
		parent::__construct();

		$this->load->library('atenda_notifications/email_queue');
		$this->load->model('atenda_notifications/email_sender');
		$this->load->model('atenda_notifications/email_source');
	}

	/** Sends up to $limit messages that are due, with one attempt each. */
	public function work(string $limit = '20')
	{
		$result = $this->email_queue->work((int) $limit);
		echo json_encode($result, JSON_PRETTY_PRINT) . PHP_EOL;
	}

	/** Queues the reminder for every confirmed attendee of an event starting within $hours. */
	public function reminders(string $hours = '24')
	{
		$window = (int) $hours;
		$rows = $this->email_source->registrations_due_for_reminder($window, date('Y-m-d H:i:s'));
		if ($rows === null) {
			throw new RuntimeException('atenda_notifications: the reminder audience could not be read.');
		}

		$queued = 0;
		$duplicated = 0;
		$skipped = 0;
		foreach ($rows as $row) {
			$result = $this->email_queue->enqueue([
				'account_id'      => (int) $row['account_id'],
				'person_id'       => (int) $row['person_id'],
				'event_id'        => (int) $row['event_id'],
				'kind'            => 'event_reminder',
				'recipient_email' => (string) $row['email'],
				'recipient_name'  => trim((string) $row['first_name'] . ' ' . (string) $row['last_name']),
				'context'         => 'reminder:' . substr((string) $row['starts_at'], 0, 16),
				'payload'         => [
					'brand_name'      => (string) ($row['account_name'] ?? 'Atenda'),
					'event_title'     => (string) $row['event_title'],
					'event_starts_at' => (string) $row['starts_at'],
					'event_venue'     => (string) ($row['venue_name'] ?? ''),
				],
			]);

			if ($result['duplicate'] === true) {
				$duplicated++;
				continue;
			}
			if ($result['skipped'] !== null) {
				$skipped++;
				continue;
			}
			$queued++;
		}

		echo json_encode(compact('queued', 'duplicated', 'skipped'), JSON_PRETTY_PRINT) . PHP_EOL;
	}

	/**
	 * Queues the ticket email for every issued ticket that has not been mailed
	 * yet; the idempotency key makes a repeated run a no-op.
	 */
	public function tickets(string $limit = '50')
	{
		$rows = $this->email_source->issued_tickets((int) $limit);
		if ($rows === null) {
			throw new RuntimeException('atenda_notifications: the ticket audience could not be read.');
		}

		$queued = 0;
		$duplicated = 0;
		$skipped = 0;
		foreach ($rows as $row) {
			$result = $this->email_queue->enqueue([
				'account_id'      => (int) $row['account_id'],
				'person_id'       => (int) $row['person_id'],
				'event_id'        => (int) $row['event_id'],
				'kind'            => 'ticket_delivery',
				'recipient_email' => (string) $row['email'],
				'recipient_name'  => trim((string) $row['first_name'] . ' ' . (string) $row['last_name']),
				'context'         => (string) $row['code'],
				'payload'         => [
					'brand_name'      => (string) ($row['account_name'] ?? 'Atenda'),
					'event_title'     => (string) $row['event_title'],
					'event_starts_at' => (string) $row['starts_at'],
					'event_venue'     => (string) ($row['venue_name'] ?? ''),
					'ticket_code'     => (string) $row['code'],
				],
			]);

			if ($result['duplicate'] === true) {
				$duplicated++;
				continue;
			}
			if ($result['skipped'] !== null) {
				$skipped++;
				continue;
			}
			$queued++;
		}

		echo json_encode(compact('queued', 'duplicated', 'skipped'), JSON_PRETTY_PRINT) . PHP_EOL;
	}

	/**
	 * Checks SPF, DKIM and DMARC in DNS for one tenant ('all' for every tenant)
	 * and stores the verdict on the sender row.
	 */
	public function check(string $account_id = 'all')
	{
		$where = $account_id === 'all' ? [] : ['account_id' => (int) $account_id];
		$senders = $this->email_sender->get_all(null, $where, 100);
		if ($senders === null) {
			throw new RuntimeException('atenda_notifications: the sender identities could not be read.');
		}

		foreach ($senders as $sender) {
			$report = $this->dns_report((string) $sender['domain'], $sender['dkim_selector'] === null ? null : (string) $sender['dkim_selector']);
			$verified = $report['spf'] !== null && $report['dkim'] !== null && $report['dmarc'] !== null;
			$this->email_sender->record_check((int) $sender['id'], $verified, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

			echo 'tenant ' . $sender['account_id'] . ' domain ' . $sender['domain'] . ' => ' . ($verified === true ? 'verified' : 'NOT verified') . PHP_EOL;
			foreach (['spf', 'dkim', 'dmarc'] as $record) {
				echo '  ' . $record . ': ' . ($report[$record] ?? 'missing') . PHP_EOL;
			}
		}
	}

	/**
	 * What DNS says about the tenant's domain.
	 *
	 * @return array{spf: ?string, dkim: ?string, dmarc: ?string, dkim_selector: ?string}
	 */
	private function dns_report(string $domain, ?string $selector): array
	{
		$spf = null;
		foreach ($this->txt_records($domain) as $record) {
			if (str_starts_with($record, 'v=spf1')) {
				$spf = $record;
			}
		}

		$dmarc = null;
		foreach ($this->txt_records('_dmarc.' . $domain) as $record) {
			if (str_starts_with($record, 'v=DMARC1')) {
				$dmarc = $record;
			}
		}

		$dkim = null;
		if ($selector !== null && $selector !== '') {
			$name = $selector . '._domainkey.' . $domain;
			$target = $name;
			$cname = dns_get_record($name, DNS_CNAME);
			if (is_array($cname) && $cname !== []) {
				$target = (string) $cname[0]['target'];
			}
			foreach ($this->txt_records($target) as $record) {
				if (str_contains($record, 'p=')) {
					$dkim = 'selector ' . $selector . ' via ' . $target;
				}
			}
		}

		return ['spf' => $spf, 'dkim' => $dkim, 'dmarc' => $dmarc, 'dkim_selector' => $selector];
	}

	/** @return list<string> */
	private function txt_records(string $name): array
	{
		$records = dns_get_record($name, DNS_TXT);
		if (!is_array($records)) {
			return [];
		}

		$values = [];
		foreach ($records as $record) {
			if (isset($record['txt'])) {
				$values[] = (string) $record['txt'];
			} elseif (isset($record['entries'])) {
				$values[] = implode('', (array) $record['entries']);
			}
		}

		return $values;
	}
}
