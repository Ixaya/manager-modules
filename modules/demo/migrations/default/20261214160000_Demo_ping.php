<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Demo_ping extends MGR_Migration_builder
{
	protected $table_name = 'demo_ping';

	public function up()
	{
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(name: 'origin', type: MgrFieldType::VarChar, constraint: 32),
			...$this->field(name: 'created_at', type: MgrFieldType::Timestamp, nullable: false),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table($this->table_name);
	}

	public function down()
	{
		$this->dbforge->drop_table($this->table_name);
	}
}
