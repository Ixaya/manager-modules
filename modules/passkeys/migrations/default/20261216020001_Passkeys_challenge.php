<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The challenges this server issued, stored hashed and claimed once.
 *
 * The options document is kept beside the challenge: verification compares the
 * browser's answer against what was issued, never against what the client
 * echoes back.
 */
class Migration_Passkeys_challenge extends MGR_Migration_builder
{
	protected $table_name = 'passkey_challenge';

	public function up()
	{
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(name: 'challenge_hash', type: MgrFieldType::Char, constraint: 64),
			...$this->field(name: 'purpose', type: MgrFieldType::VarChar, constraint: 20),
			...$this->field(name: 'user_id', type: MgrFieldType::Int, unsigned: true, nullable: true),
			...$this->field(name: 'options', type: MgrFieldType::Text),
			...$this->field(name: 'expires_at', type: MgrFieldType::Timestamp, nullable: false),
			...$this->field(name: 'consumed_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: false),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table($this->table_name);

		$this->add_index(table: $this->table_name, columns: 'challenge_hash', unique: true);
		$this->add_index(table: $this->table_name, columns: ['purpose', 'user_id']);
		$this->add_index(table: $this->table_name, columns: 'expires_at');

		$this->modify_field_timestamp(table: $this->table_name, column: 'create_date', on_update: false);
	}

	public function down()
	{
		$this->dbforge->drop_table($this->table_name);
	}
}
