<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Saml_assertion_replay extends MGR_Migration_builder
{
	protected string $table_name = 'saml_assertion_replay';

	public function up()
	{
		$this->start_ddl_transaction();

		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(name: 'assertion_id_hash', type: MgrFieldType::VarChar, constraint: 64, unique: true),
			...$this->field(name: 'expires_at', type: MgrFieldType::Int),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->add_key('expires_at');
		$this->dbforge->create_table($this->table_name);

		$this->modify_field_timestamp(table: $this->table_name, column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: $this->table_name, column: 'last_update');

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
