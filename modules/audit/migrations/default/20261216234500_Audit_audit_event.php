<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * One table, one row per recorded event.
 *
 * No foreign key to `user` on purpose: deleting a user must not delete the
 * history of what that user did, which is what ON DELETE CASCADE would do.
 * The actor is named twice — by id when the user still exists, and by the
 * snapshot in actor_label that survives the row.
 */
class Migration_Audit_audit_event extends MGR_Migration_builder
{
	protected string $table_name = 'audit_event';

	public function up()
	{
		$this->start_ddl_transaction();

		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(name: 'occurred_at', type: MgrFieldType::DateTime),
			...$this->field(name: 'user_id', type: MgrFieldType::Int, unsigned: true, nullable: true),
			...$this->field(name: 'actor_label', type: MgrFieldType::VarChar, constraint: 191, nullable: true),
			...$this->field(name: 'ip', type: MgrFieldType::VarChar, constraint: 45, nullable: true),
			...$this->field(name: 'user_agent', type: MgrFieldType::VarChar, constraint: 512, nullable: true),
			...$this->field(name: 'auth_method', type: MgrFieldType::VarChar, constraint: 16, nullable: true),
			...$this->field(name: 'action', type: MgrFieldType::VarChar, constraint: 100),
			...$this->field(name: 'entity_type', type: MgrFieldType::VarChar, constraint: 100, nullable: true),
			...$this->field(name: 'entity_id', type: MgrFieldType::VarChar, constraint: 191, nullable: true),
			...$this->field(name: 'result', type: MgrFieldType::VarChar, constraint: 16, default: 'success'),
			// TEXT, not JSON: PostgreSQL's JSONB rewrites the text it was given
			// (key order, spacing) and the chain hashes the stored bytes.
			...$this->field(name: 'data_before', type: MgrFieldType::Text, nullable: true),
			...$this->field(name: 'data_after', type: MgrFieldType::Text, nullable: true),
			...$this->field(name: 'context', type: MgrFieldType::Text, nullable: true),
			...$this->field(name: 'prev_hash', type: MgrFieldType::Char, constraint: 64, nullable: true),
			...$this->field(name: 'hash', type: MgrFieldType::Char, constraint: 64, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table($this->table_name);

		// The four filters the screen offers, each with the column the range
		// and the equality lookups actually use.
		$this->add_index(table: $this->table_name, columns: ['occurred_at']);
		$this->add_index(table: $this->table_name, columns: ['user_id', 'occurred_at']);
		$this->add_index(table: $this->table_name, columns: ['entity_type', 'entity_id']);
		$this->add_index(table: $this->table_name, columns: ['action']);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->drop_index(table: $this->table_name, columns: ['action']);
		$this->drop_index(table: $this->table_name, columns: ['entity_type', 'entity_id']);
		$this->drop_index(table: $this->table_name, columns: ['user_id', 'occurred_at']);
		$this->drop_index(table: $this->table_name, columns: ['occurred_at']);
		$this->dbforge->drop_table($this->table_name);

		$this->end_ddl_transaction();
	}
}
