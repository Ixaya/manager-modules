<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Rbac_user_permission extends MGR_Migration_builder
{
	protected string $table_name = 'user_permission';

	public function up()
	{
		$this->start_ddl_transaction();

		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(name: 'user_id', type: MgrFieldType::Int, unsigned: true),
			...$this->field(name: 'permission_id', type: MgrFieldType::Int, unsigned: true),
			// allow | deny. VarChar on every engine: MgrFieldType::Enum is only enforced on MySQL.
			...$this->field(name: 'effect', type: MgrFieldType::VarChar, constraint: 5),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table($this->table_name);

		$this->add_index(table: $this->table_name, columns: ['user_id', 'permission_id'], unique: true);
		$this->add_foreign_key(table: $this->table_name, column: 'user_id', ref_table: 'user', on_delete: 'CASCADE');
		$this->add_foreign_key(table: $this->table_name, column: 'permission_id', ref_table: 'permission', on_delete: 'CASCADE');

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->dbforge->drop_table($this->table_name);

		$this->end_ddl_transaction();
	}
}
