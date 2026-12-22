<?php

/**
 * The history is a record, not a working table: every path the model exposes
 * to change a row refuses, and the API exposes no such path at all.
 */
final class Audit_append_onlyTest extends AuditTestCase
{
	private int $event_id = 0;

	protected function setUp(): void
	{
		parent::setUp();

		get_instance()->load->model('audit/audit_event');

		$this->event_id = (int) Audit_events::record([
			'action' => 'note.created',
			'entity_type' => 'note',
			'entity_id' => '1',
			'after' => ['title' => 'Draft'],
			'user_id' => self::$member_id,
		]);
	}

	public function test_every_write_path_of_the_model_refuses_and_the_row_survives(): void
	{
		$model = get_instance()->audit_event;
		$before = $this->audit_row($this->event_id);

		$refusals = 0;

		try {
			$model->update(['action' => 'note.deleted'], $this->event_id);
		} catch (RuntimeException $exception) {
			$this->assertSame(Audit_event::WRITE_REFUSED, $exception->getMessage());
			$refusals++;
		}

		try {
			$model->update_where(['action' => 'note.deleted'], ['id' => $this->event_id]);
		} catch (RuntimeException $exception) {
			$refusals++;
		}

		try {
			$model->delete($this->event_id);
		} catch (RuntimeException $exception) {
			$refusals++;
		}

		try {
			$model->delete_where(['id' => $this->event_id]);
		} catch (RuntimeException $exception) {
			$refusals++;
		}

		$this->assertSame(4, $refusals);
		$this->assertSame($before, $this->audit_row($this->event_id));
		$this->assertSame(1, $this->audit_count());
	}

	public function test_the_api_exposes_no_action_that_changes_an_entry(): void
	{
		$this->assertFileExists(__DIR__ . '/../controllers/api/Events.php');

		require_once __DIR__ . '/../controllers/api/Events.php';

		$actions = [];
		foreach (get_class_methods('Events') as $method) {
			if (preg_match('/^[a-z_]+_(get|post|put|delete|patch)$/', $method) === 1) {
				$actions[] = $method;
			}
		}

		sort($actions);

		$this->assertSame(['export_get', 'index_get', 'purge_post', 'verify_get'], $actions);
	}

	public function test_the_purge_is_the_one_deletion_and_it_goes_through_the_model(): void
	{
		$this->db->query('UPDATE audit_event SET occurred_at = ? WHERE id = ?', ['2020-01-01 00:00:00', $this->event_id]);
		get_instance()->config->set_item('audit_purge_enabled', true);
		get_instance()->load->library('audit/audit_lib');

		$result = get_instance()->audit_lib->purge(self::$admin_id, '2020-06-01');

		$this->assertIsArray($result);
		$this->assertSame(1, $result['removed']);
		$this->assertSame(0, $this->audit_count() - 1);
		$this->assertSame([], $this->audit_row($this->event_id));
	}
}
