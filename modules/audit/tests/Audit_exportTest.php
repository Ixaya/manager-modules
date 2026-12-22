<?php

/**
 * An export is the query with a file around it: same filters, same rows, same
 * order — the two formats only differ in how a nested document is written.
 */
final class Audit_exportTest extends AuditTestCase
{
	private Audit_lib $audit;

	protected function setUp(): void
	{
		parent::setUp();

		get_instance()->load->library('audit/audit_lib');
		$this->audit = get_instance()->audit_lib;

		$this->audit_seed();
	}

	public function test_the_json_export_carries_exactly_what_the_query_returns(): void
	{
		$query = ['action' => 'note.created'];

		$page = $this->audit->search(self::$admin_id, $query);
		$export = $this->audit->export(self::$admin_id, $query, 'json');

		$this->assertIsArray($page);
		$this->assertIsArray($export);
		$this->assertSame(3, $page['total']);
		$this->assertSame(3, $export['total']);

		$document = json_decode($export['body'], true);

		$this->assertIsArray($document);
		$this->assertSame(3, $document['total']);
		$this->assertSame(array_column($page['rows'], 'id'), array_column($document['events'], 'id'));
		$this->assertSame($page['rows'], $document['events']);
	}

	public function test_the_csv_export_has_one_header_and_one_line_per_row(): void
	{
		$query = ['action' => 'note.created'];
		$export = $this->audit->export(self::$admin_id, $query, 'csv');

		$this->assertIsArray($export);
		$this->assertSame('text/csv', $export['content_type']);
		$this->assertStringEndsWith('.csv', $export['filename']);

		$lines = array_values(array_filter(explode("\n", trim($export['body']))));

		$this->assertCount(4, $lines);
		$this->assertSame(Audit_export::COLUMNS, str_getcsv($lines[0], escape: '\\'));

		$header = str_getcsv($lines[0], escape: '\\');
		$id_column = array_search('id', $header, true);
		$action_column = array_search('action', $header, true);

		$exported = [];
		foreach (array_slice($lines, 1) as $line) {
			$cells = str_getcsv($line, escape: '\\');
			$exported[(int) $cells[$id_column]] = $cells[$action_column];
		}

		$page = $this->audit->search(self::$admin_id, $query);
		$this->assertSame(array_column($page['rows'], 'id'), array_keys($exported));
		$this->assertSame(['note.created', 'note.created', 'note.created'], array_values($exported));
	}

	public function test_both_formats_respect_every_filter(): void
	{
		$query = [
			'action' => 'note.created',
			'entity_id' => '7',
			'from' => '2000-01-01',
			'to' => date('Y-m-d'),
		];

		$page = $this->audit->search(self::$admin_id, $query);
		$json = json_decode($this->audit->export(self::$admin_id, $query, 'json')['body'], true);

		$this->assertSame(2, $page['total']);
		$this->assertSame(['7', '7'], array_column($page['rows'], 'entity_id'));
		$this->assertSame(array_column($page['rows'], 'id'), array_column($json['events'], 'id'));
	}

	public function test_an_unknown_format_is_refused(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$this->audit->export(self::$admin_id, [], 'xlsx');
	}

	public function test_a_caller_without_the_permission_gets_no_file(): void
	{
		$this->audit_revoke_all();

		$this->expectException(Audit_denied_exception::class);

		$this->audit->export(self::$admin_id, [], 'json');
	}

	/** Four entries: two of one action on entity 7, one on entity 9, one other action. */
	private function audit_seed(): void
	{
		Audit_events::record(['action' => 'note.created', 'entity_type' => 'note', 'entity_id' => '7', 'after' => ['title' => 'A'], 'user_id' => self::$member_id]);
		Audit_events::record(['action' => 'note.created', 'entity_type' => 'note', 'entity_id' => '7', 'after' => ['title' => 'B'], 'user_id' => self::$member_id]);
		Audit_events::record(['action' => 'note.created', 'entity_type' => 'note', 'entity_id' => '9', 'after' => ['title' => 'C'], 'user_id' => self::$member_id]);
		Audit_events::record(['action' => 'note.deleted', 'entity_type' => 'note', 'entity_id' => '9', 'before' => ['title' => 'C'], 'user_id' => self::$member_id]);
	}
}
