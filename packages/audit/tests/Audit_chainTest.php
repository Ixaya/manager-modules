<?php

/**
 * What the seal is worth: a clean trail verifies, a rewritten row does not,
 * and a purge leaves a boundary the verifier names instead of failing on.
 */
final class Audit_chainTest extends AuditTestCase
{
	private Audit_lib $audit;

	protected function setUp(): void
	{
		parent::setUp();

		get_instance()->load->library('audit/audit_lib');
		$this->audit = get_instance()->audit_lib;
	}

	public function test_a_clean_trail_verifies(): void
	{
		$ids = $this->audit_seed(3);

		$result = $this->audit->verify(self::$admin_id);

		$this->assertIsArray($result);
		$this->assertTrue($result['ok']);
		$this->assertTrue($result['sealed']);
		$this->assertSame(3, $result['checked']);
		$this->assertSame((int) $ids[0], $result['first_id']);
		$this->assertSame((int) $ids[2], $result['last_id']);
		$this->assertNull($result['broken_at']);
		$this->assertNull($result['reason']);
	}

	public function test_a_rewritten_row_is_reported(): void
	{
		$ids = $this->audit_seed(3);

		// The one path the model cannot stop — a raw statement — which is
		// exactly what the chain exists to make visible.
		$this->db->query('UPDATE audit_event SET action = ? WHERE id = ?', ['note.hidden', $ids[1]]);

		$result = $this->audit->verify(self::$admin_id);

		$this->assertIsArray($result);
		$this->assertFalse($result['ok']);
		$this->assertSame((int) $ids[1], $result['broken_at']);
		$this->assertSame(Audit_lib::REASON_HASH, $result['reason']);
	}

	public function test_a_broken_link_is_reported(): void
	{
		$ids = $this->audit_seed(3);

		$this->db->query('UPDATE audit_event SET prev_hash = ? WHERE id = ?', [str_repeat('a', 64), $ids[2]]);

		$result = $this->audit->verify(self::$admin_id);

		$this->assertIsArray($result);
		$this->assertFalse($result['ok']);
		$this->assertSame((int) $ids[2], $result['broken_at']);
		$this->assertSame(Audit_lib::REASON_LINK, $result['reason']);
	}

	public function test_a_row_written_without_a_seal_breaks_the_chain(): void
	{
		$this->audit_seed(2);

		get_instance()->config->set_item('audit_chain', false);
		$unsealed_id = (int) Audit_events::record(['action' => 'note.unsealed']);
		get_instance()->config->set_item('audit_chain', true);

		$result = $this->audit->verify(self::$admin_id);

		$this->assertIsArray($result);
		$this->assertFalse($result['ok']);
		$this->assertSame(Audit_lib::REASON_UNSEALED, $result['reason']);
		$this->assertSame($unsealed_id, $result['broken_at']);
	}

	public function test_with_the_chain_off_the_verifier_says_it_sealed_nothing(): void
	{
		get_instance()->config->set_item('audit_chain', false);
		$this->audit_seed(2);

		$result = $this->audit->verify(self::$admin_id);

		$this->assertIsArray($result);
		$this->assertTrue($result['ok']);
		$this->assertFalse($result['sealed']);
		$this->assertSame(2, $result['checked']);
	}

	public function test_a_purge_records_itself_and_the_remaining_trail_still_verifies(): void
	{
		$ids = $this->audit_seed(3);

		// Backdate the fixture: occurred_at is part of the seal, so the change is
		// made before anything is verified again, and those rows are about to go.
		foreach ($ids as $id) {
			$this->db->query('UPDATE audit_event SET occurred_at = ? WHERE id = ?', ['2020-01-01 10:00:00', $id]);
		}

		get_instance()->config->set_item('audit_purge_enabled', true);

		$purged = $this->audit->purge(self::$admin_id, '2021-01-01');

		$this->assertIsArray($purged);
		$this->assertSame(3, $purged['removed']);
		$this->assertSame('2021-01-01 23:59:59', $purged['before']);
		$this->assertSame(1, $this->audit_count());

		$purge_rows = $this->db->where('action', 'audit.purged')->get('audit_event')->result_array();
		$this->assertCount(1, $purge_rows);
		$this->assertSame('{"before":"2021-01-01 23:59:59","removed":3}', $purge_rows[0]['context']);

		$result = $this->audit->verify(self::$admin_id);

		$this->assertIsArray($result);
		$this->assertTrue($result['ok']);
		$this->assertSame(1, $result['checked']);
		$this->assertSame((int) $purge_rows[0]['id'], $result['first_id']);
		$this->assertNull($result['anchor_prev_hash']);
	}

	/** Records $how_many entries and returns their ids, oldest first. */
	private function audit_seed(int $how_many): array
	{
		$ids = [];

		for ($index = 1; $index <= $how_many; $index++) {
			$ids[] = Audit_events::record([
				'action' => 'note.created',
				'entity_type' => 'note',
				'entity_id' => (string) $index,
				'after' => ['title' => "Note {$index}"],
			]);
		}

		return $ids;
	}
}
