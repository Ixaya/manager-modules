<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Email_composer.php';

/**
 * The copy of the four emails: what each one says, which one carries the QR, and
 * which ones may be opted out of.
 */
class Email_composerTest extends CITestCase
{
	/** @var Email_composer */
	private $composer;

	protected function setUp(): void
	{
		$this->composer = new Email_composer();
	}

	public function test_every_kind_has_its_own_subject(): void
	{
		$subjects = [];
		foreach (Email_composer::KINDS as $kind) {
			$payload = $kind === 'ticket_delivery' ? ['ticket_code' => 'ATND-1'] : ['event_title' => 'Congreso'];
			$subjects[] = $this->composer->compose($kind, $payload)['subject'];
		}

		$this->assertSame($subjects, array_unique($subjects), 'two kinds must not share a subject');
	}

	public function test_an_unknown_kind_is_refused(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->composer->compose('marketing_blast', []);
	}

	public function test_the_ticket_email_needs_a_code_and_carries_the_qr_payload(): void
	{
		$message = $this->composer->compose('ticket_delivery', [
			'ticket_code' => 'ATND-2026-0001',
			'event_title' => 'Congreso',
		]);

		$this->assertSame('ATND-2026-0001', $message['qr_payload']);
		$this->assertStringContainsString('cid:ticket-qr.png', $message['html']);
		$this->assertStringContainsString('ATND-2026-0001', $message['text']);
	}

	public function test_a_ticket_email_without_a_code_is_refused(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->composer->compose('ticket_delivery', ['event_title' => 'Congreso']);
	}

	public function test_the_boleto_says_it_cannot_be_opted_out_of(): void
	{
		$ticket = $this->composer->compose('ticket_delivery', ['ticket_code' => 'ATND-1']);
		$this->assertStringContainsString('no puede darse de baja', $ticket['text']);

		$reminder = $this->composer->compose('event_reminder', [
			'event_title' => 'Congreso',
			'unsubscribe_url' => 'https://eventos.example.test/baja?token=x',
		]);
		$this->assertStringContainsString('https://eventos.example.test/baja?token=x', $reminder['text']);
	}

	public function test_the_essential_list_is_exactly_the_boleto_pair(): void
	{
		$this->assertSame(['ticket_delivery', 'registration_confirmation'], Email_composer::ESSENTIAL);
	}

	public function test_values_are_escaped_in_the_html(): void
	{
		$message = $this->composer->compose('event_reminder', [
			'event_title' => '<script>alert(1)</script>',
		]);

		$this->assertStringNotContainsString('<script>', $message['html']);
		$this->assertStringContainsString('&lt;script&gt;', $message['html']);
	}
}
