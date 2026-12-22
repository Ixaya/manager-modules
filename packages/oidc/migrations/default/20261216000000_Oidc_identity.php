<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Oidc_identity extends MGR_Migration_builder
{
	protected string $table_name = 'oidc_identity';

	public function up()
	{
		$this->start_ddl_transaction();

		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(name: 'issuer', type: MgrFieldType::VarChar, constraint: 255),
			...$this->field(name: 'subject', type: MgrFieldType::VarChar, constraint: 255),
			...$this->field(name: 'user_id', type: MgrFieldType::Int, unsigned: true),
			...$this->field(name: 'email', type: MgrFieldType::VarChar, constraint: 100, nullable: true),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table($this->table_name);

		$this->modify_field_timestamp(table: $this->table_name, column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: $this->table_name, column: 'last_update');

		// One subject per issuer: the mapping must not be ambiguous.
		$this->add_index(table: $this->table_name, columns: ['issuer', 'subject'], unique: true);
		$this->add_index(table: $this->table_name, columns: 'user_id');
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

		$this->modify_field_timestamp(table: $this->table_name, column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: $this->table_name, column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table($this->table_name);

		$this->end_ddl_transaction();
	}
}
