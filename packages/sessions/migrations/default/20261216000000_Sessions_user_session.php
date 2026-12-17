<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Sessions_user_session extends MGR_Migration_builder
{
	protected string $table_name = 'user_session';

	public function up()
	{
		$this->start_ddl_transaction();

		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(name: 'user_id', type: MgrFieldType::Int, unsigned: true),
			...$this->field(name: 'session_id', type: MgrFieldType::VarChar, constraint: 40),
			...$this->field(name: 'ip', type: MgrFieldType::VarChar, constraint: 45),
			...$this->field(name: 'user_agent', type: MgrFieldType::VarChar, constraint: 512, nullable: true),
			...$this->field(name: 'device_label', type: MgrFieldType::VarChar, constraint: 100),
			...$this->field(name: 'auth_method', type: MgrFieldType::VarChar, constraint: 16, default: 'password'),
			...$this->field(name: 'created_at', type: MgrFieldType::Timestamp),
			...$this->field(name: 'last_seen_at', type: MgrFieldType::Timestamp),
			...$this->field(name: 'revoked_at', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table($this->table_name);

		// The framework's session id is 40 chars (ci_sessions.id); one row per session.
		$this->add_index(table: $this->table_name, columns: ['session_id'], unique: true);
		$this->add_index(table: $this->table_name, columns: ['user_id']);
		$this->add_foreign_key(
			table: $this->table_name,
			column: 'user_id',
			ref_table: 'user',
			on_delete: 'CASCADE'
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->drop_foreign_key($this->table_name, 'user_id');
		$this->drop_index(table: $this->table_name, columns: ['user_id']);
		$this->drop_index(table: $this->table_name, columns: ['session_id'], unique: true);
		$this->dbforge->drop_table($this->table_name);

		$this->end_ddl_transaction();
	}
}
