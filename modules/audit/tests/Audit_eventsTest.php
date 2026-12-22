<?php

/**
 * The event contract: one call writes what happened, who did it and what the
 * row looked like on either side of it.
 */
final class Audit_eventsTest extends AuditTestCase
{
	public function test_create_update_and_delete_leave_three_entries_in_order(): void
	{
		$ids = [
			Audit_events::record([
				'action' => 'note.created',
				'entity_type' => 'note',
				'entity_id' => '7',
				'after' => ['title' => 'Draft', 'body' => 'first'],
				'user_id' => self::$member_id,
			]),
			Audit_events::record([
				'action' => 'note.updated',
				'entity_type' => 'note',
				'entity_id' => '7',
				'before' => ['title' => 'Draft', 'body' => 'first'],
				'after' => ['title' => 'Final', 'body' => 'first'],
				'user_id' => self::$member_id,
			]),
			Audit_events::record([
				'action' => 'note.deleted',
				'entity_type' => 'note',
				'entity_id' => '7',
				'before' => ['title' => 'Final', 'body' => 'first'],
				'user_id' => self::$member_id,
			]),
		];

		$this->assertNotContains(null, $ids);
		$this->assertSame(3, $this->audit_count());

		$rows = array_map($this->audit_row(...), $ids);

		$this->assertSame(['note.created', 'note.updated', 'note.deleted'], array_column($rows, 'action'));
		$this->assertSame(['note', 'note', 'note'], array_column($rows, 'entity_type'));
		$this->assertSame(['7', '7', '7'], array_column($rows, 'entity_id'));
		$this->assertSame(['success', 'success', 'success'], array_column($rows, 'result'));

		$this->assertNull($rows[0]['data_before']);
		$this->assertSame('{"title":"Draft","body":"first"}', $rows[0]['data_after']);
		$this->assertSame('{"title":"Draft","body":"first"}', $rows[1]['data_before']);
		$this->assertSame('{"title":"Final","body":"first"}', $rows[1]['data_after']);
		$this->assertSame('{"title":"Final","body":"first"}', $rows[2]['data_before']);
		$this->assertNull($rows[2]['data_after']);
	}

	public function test_each_entry_says_who_did_it_from_where(): void
	{
		$id = Audit_events::record([
			'action' => 'note.created',
			'entity_type' => 'note',
			'entity_id' => 11,
			'user_id' => self::$admin_id,
		]);

		$row = $this->audit_row($id);

		$this->assertSame(self::$admin_id, (int) $row['user_id']);
		$this->assertSame('127.0.0.1', $row['ip']);
		$this->assertSame('PHPUnit', $row['user_agent']);
		$this->assertSame('none', $row['auth_method']);
		$this->assertSame('11', $row['entity_id']);
		$this->assertNotSame('', (string) $row['occurred_at']);
	}

	public function test_a_malformed_event_is_dropped_and_leaves_the_operation_alone(): void
	{
		$id = Audit_events::record(['action' => 'note.created', 'who' => 'me']);

		$this->assertNull($id);
		$this->assertSame(0, $this->audit_count());
	}

	public function test_strict_mode_refuses_a_malformed_event_out_loud(): void
	{
		get_instance()->config->set_item('audit_strict', true);

		$this->expectException(InvalidArgumentException::class);

		Audit_events::record(['action' => 'Not An Action']);
	}

	public function test_strict_mode_refuses_a_result_outside_the_vocabulary(): void
	{
		get_instance()->config->set_item('audit_strict', true);

		$this->expectException(InvalidArgumentException::class);

		Audit_events::record(['action' => 'note.created', 'result' => 'maybe']);
	}

	public function test_the_chain_links_each_entry_to_the_one_before_it(): void
	{
		$first = Audit_events::record(['action' => 'note.created', 'result' => 'success']);
		$second = Audit_events::record(['action' => 'note.updated', 'result' => 'success']);

		$first_row = $this->audit_row($first);
		$second_row = $this->audit_row($second);

		$this->assertNull($first_row['prev_hash']);
		$this->assertSame($first_row['hash'], $second_row['prev_hash']);
		$this->assertSame(hash('sha256', (new Audit_chain())->payload($second_row)), $second_row['hash']);
	}

	public function test_with_the_chain_off_nothing_is_sealed(): void
	{
		get_instance()->config->set_item('audit_chain', false);

		$row = $this->audit_row(Audit_events::record(['action' => 'note.created']));

		$this->assertNull($row['hash']);
		$this->assertNull($row['prev_hash']);
	}

	/**
	 * A request the framework identified by key (no session) still says who
	 * acted: `MGR_Rest_Controller::$user_id` is that identity, and the recorder
	 * reads it without the caller repeating it.
	 */
	public function test_a_key_authenticated_request_records_its_user_and_method(): void
	{
		$ci = get_instance();
		$ci->user_id = self::$member_id;

		try {
			$row = $this->audit_row(Audit_events::record(['action' => 'note.created']));
		} finally {
			unset($ci->user_id);
		}

		$this->assertSame(self::$member_id, (int) $row['user_id']);
		$this->assertSame('api_key', $row['auth_method']);
		$this->assertNull($row['actor_label']);
	}

	/**
	 * The identity snapshot describes the row's own user: recording an action
	 * on somebody else never stamps the requester's identity on it.
	 */
	public function test_a_named_user_does_not_inherit_the_requesters_identity(): void
	{
		$ci = get_instance();
		$ci->load->library('session');
		$ci->session->set_userdata(['user_id' => self::$member_id, 'identity' => self::MEMBER_IDENTITY]);

		try {
			$other = $this->audit_row(Audit_events::record([
				'action' => 'user.suspended',
				'entity_type' => 'user',
				'entity_id' => self::$admin_id,
				'user_id' => self::$admin_id,
			]));
			$own = $this->audit_row(Audit_events::record(['action' => 'note.created']));
		} finally {
			$ci->session->unset_userdata(['user_id', 'identity']);
		}

		$this->assertSame(self::$admin_id, (int) $other['user_id']);
		$this->assertNull($other['actor_label']);

		$this->assertSame(self::$member_id, (int) $own['user_id']);
		$this->assertSame(self::MEMBER_IDENTITY, $own['actor_label']);
	}
}
