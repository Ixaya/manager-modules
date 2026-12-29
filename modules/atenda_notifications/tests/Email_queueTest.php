<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The queue's promises, against the migrated schema: one email per event, an
 * opt-out that silences optional mail but never the boleto, and a hard bounce
 * that silences the address for everything.
 */
class Email_queueTest extends CITestCase
{
	private const EMAIL = 'phpunit_atenda@example.test';

	/** @var int */
	private $account_id;

	/** @var int */
	private $person_id;

	protected function setUp(): void
	{
		$this->load->database();

		if (!$this->db->table_exists('atenda_email_message')) {
			$this->markTestSkipped('Run the module migrations first: this test proves the queue schema.');
		}

		$this->clean_up();
		$this->load->library('atenda_notifications/email_queue');

		$now = date('Y-m-d H:i:s');
		$this->db->insert('atenda_account', [
			'slug' => 'phpunit-atenda', 'name' => 'Phpunit Atenda', 'timezone' => 'America/Mexico_City',
			'currency' => 'MXN', 'locale' => 'es', 'status' => 'active',
			'create_date' => $now, 'last_update' => $now,
		]);
		$this->account_id = (int) $this->db->insert_id();

		$this->db->insert('atenda_person', [
			'account_id' => $this->account_id, 'email' => self::EMAIL, 'first_name' => 'Prueba',
			'last_name' => 'Unitaria', 'status' => 'active', 'create_date' => $now, 'last_update' => $now,
		]);
		$this->person_id = (int) $this->db->insert_id();

		$this->db->insert('atenda_email_sender', [
			'account_id' => $this->account_id, 'domain' => 'example.test', 'from_email' => 'no-reply@example.test',
			'from_name' => 'Atenda prueba', 'provider' => 'smtp',
			'create_date' => $now, 'last_update' => $now,
		]);
	}

	protected function tearDown(): void
	{
		$this->clean_up();
	}

	private function clean_up(): void
	{
		$messages = $this->db->select('id')->where('recipient_email', self::EMAIL)->get('atenda_email_message')->result_array();
		foreach ($messages as $message) {
			$this->db->where('message_id', $message['id'])->delete('atenda_email_log');
		}
		$this->db->where('recipient_email', self::EMAIL)->delete('atenda_email_message');
		$this->db->where('email', self::EMAIL)->delete('atenda_email_suppression');
		$this->db->where('account_id', $this->account_id ?? 0)->delete('atenda_email_sender');
		$this->db->where('email', self::EMAIL)->delete('atenda_person');
		$this->db->where('slug', 'phpunit-atenda')->delete('atenda_account');
	}

	/** @return array{id: ?int, duplicate: bool, skipped: ?string} */
	private function enqueue(string $kind, string $context = 'ctx-1'): array
	{
		return $this->email_queue->enqueue([
			'account_id'      => $this->account_id,
			'person_id'       => $this->person_id,
			'event_id'        => 0,
			'kind'            => $kind,
			'recipient_email' => self::EMAIL,
			'context'         => $context,
			'payload'         => ['event_title' => 'Congreso de prueba', 'ticket_code' => 'ATND-PHPUNIT-1'],
		]);
	}

	public function test_the_same_event_queues_one_email(): void
	{
		$first = $this->enqueue('event_reminder');
		$second = $this->enqueue('event_reminder');

		$this->assertFalse($first['duplicate']);
		$this->assertTrue($second['duplicate']);
		$this->assertSame($first['id'], $second['id']);

		$count = $this->db->where('recipient_email', self::EMAIL)->count_all_results('atenda_email_message');
		$this->assertSame(1, $count);
	}

	public function test_a_new_context_is_a_new_email(): void
	{
		$this->enqueue('agenda_change', 'session-1');
		$moved = $this->enqueue('agenda_change', 'session-1-moved');

		$this->assertNotNull($moved['id']);
		$this->assertFalse($moved['duplicate']);
	}

	public function test_an_opt_out_silences_optional_mail(): void
	{
		$this->db->insert('atenda_notification_subscription', [
			'person_id' => $this->person_id, 'series_id' => 0, 'topic' => 'all',
			'channel' => 'email', 'status' => 'unsubscribed', 'create_date' => date('Y-m-d H:i:s'),
		]);

		$this->assertSame('unsubscribed', $this->enqueue('event_reminder')['skipped']);
	}

	public function test_an_opt_out_never_blocks_the_boleto(): void
	{
		$this->db->insert('atenda_notification_subscription', [
			'person_id' => $this->person_id, 'series_id' => 0, 'topic' => 'all',
			'channel' => 'email', 'status' => 'unsubscribed', 'create_date' => date('Y-m-d H:i:s'),
		]);

		$result = $this->enqueue('ticket_delivery', 'ATND-PHPUNIT-1');

		$this->assertNull($result['skipped']);
		$this->assertNotNull($result['id']);
	}

	public function test_a_hard_bounce_silences_the_address_for_everything(): void
	{
		$this->db->insert('atenda_email_suppression', [
			'account_id' => $this->account_id, 'email' => self::EMAIL, 'reason' => 'hard_bounce',
			'source' => 'provider', 'create_date' => date('Y-m-d H:i:s'),
		]);

		$this->assertSame('suppressed', $this->enqueue('ticket_delivery', 'ATND-PHPUNIT-2')['skipped']);
	}

	public function test_the_opt_out_token_round_trips_and_refuses_tampering(): void
	{
		$token = $this->email_queue->token($this->account_id, $this->person_id);
		$this->assertSame([$this->account_id, $this->person_id], $this->email_queue->decode_token($token));

		$tampered = ($token[0] === 'A' ? 'B' : 'A') . substr($token, 1);
		$this->assertNull($this->email_queue->decode_token($tampered));
	}

	public function test_a_tenant_without_a_sender_cannot_queue(): void
	{
		$this->db->where('account_id', $this->account_id)->delete('atenda_email_sender');

		$this->expectException(RuntimeException::class);
		$this->enqueue('event_reminder');
	}
}
