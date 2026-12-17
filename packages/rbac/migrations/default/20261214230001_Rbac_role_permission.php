<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Rbac_role_permission extends MGR_Migration_builder
{
	protected string $table_name = 'role_permission';

	public function up()
	{
		$this->start_ddl_transaction();

		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(name: 'role', type: MgrFieldType::VarChar, constraint: 100),
			...$this->field(name: 'permission_id', type: MgrFieldType::Int, unsigned: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table($this->table_name);

		// `role` holds a group name, and `group.name` carries no unique key, so no foreign key can reference it.
		$this->add_index(table: $this->table_name, columns: ['role', 'permission_id'], unique: true);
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
