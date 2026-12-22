<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Who uses a file: one row per (file, module, owner), so a delete can say who
 * would break instead of breaking them.
 */
class Migration_Media_reference extends MGR_Migration_builder
{
	protected string $table_name = 'media_reference';

	public function up()
	{
		$this->start_ddl_transaction();

		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(name: 'file_id', type: MgrFieldType::Int, unsigned: true),
			...$this->field(name: 'module', type: MgrFieldType::VarChar, constraint: 50),
			...$this->field(name: 'owner_type', type: MgrFieldType::VarChar, constraint: 100),
			...$this->field(name: 'owner_id', type: MgrFieldType::VarChar, constraint: 100),
			...$this->field(name: 'created_at', type: MgrFieldType::Timestamp),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table($this->table_name);

		$this->add_index(table: $this->table_name, columns: ['file_id', 'module', 'owner_type', 'owner_id'], unique: true);
		$this->add_foreign_key(
			table: $this->table_name,
			column: 'file_id',
			ref_table: 'media_file',
			on_delete: 'CASCADE'
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->drop_foreign_key($this->table_name, 'file_id');
		$this->drop_index(
			table: $this->table_name,
			columns: ['file_id', 'module', 'owner_type', 'owner_id'],
			unique: true
		);
		$this->dbforge->drop_table($this->table_name);

		$this->end_ddl_transaction();
	}
}
