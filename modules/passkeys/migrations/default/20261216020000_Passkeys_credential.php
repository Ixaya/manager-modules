<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * One registered passkey, plus the counter the clone check reads.
 *
 * credential_id is the WebAuthn id in base64url and travels as Text; the unique
 * key lives on its sha256 so the index has a fixed width on every engine.
 */
class Migration_Passkeys_credential extends MGR_Migration_builder
{
	protected $table_name = 'passkey_credential';

	public function up()
	{
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(name: 'user_id', type: MgrFieldType::Int, unsigned: true),
			...$this->field(name: 'credential_id', type: MgrFieldType::Text),
			...$this->field(name: 'credential_id_hash', type: MgrFieldType::Char, constraint: 64),
			...$this->field(name: 'user_handle', type: MgrFieldType::VarChar, constraint: 88),
			...$this->field(name: 'public_key', type: MgrFieldType::Text),
			...$this->field(name: 'sign_count', type: MgrFieldType::BigInt, unsigned: true, default: 0),
			...$this->field(name: 'aaguid', type: MgrFieldType::VarChar, constraint: 36, default: '00000000-0000-0000-0000-000000000000'),
			...$this->field(name: 'attestation_type', type: MgrFieldType::VarChar, constraint: 32, nullable: true),
			...$this->field(name: 'transports', type: MgrFieldType::VarChar, constraint: 120, nullable: true),
			...$this->field(name: 'name', type: MgrFieldType::VarChar, constraint: 100),
			...$this->field(name: 'backup_eligible', type: MgrFieldType::SmallInt, unsigned: true, default: 0),
			...$this->field(name: 'backup_status', type: MgrFieldType::SmallInt, unsigned: true, default: 0),
			...$this->field(name: 'uv_initialized', type: MgrFieldType::SmallInt, unsigned: true, default: 0),
			...$this->field(name: 'cloned_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: false),
			...$this->field(name: 'last_used_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table($this->table_name);

		$this->add_index(table: $this->table_name, columns: 'credential_id_hash', unique: true);
		$this->add_index(table: $this->table_name, columns: 'user_id');
		$this->add_foreign_key(
			table: $this->table_name,
			column: 'user_id',
			ref_table: 'user',
			on_delete: 'CASCADE'
		);

		$this->modify_field_timestamp(table: $this->table_name, column: 'last_update');
		$this->modify_field_timestamp(table: $this->table_name, column: 'create_date', on_update: false);
	}

	public function down()
	{
		$this->modify_field_timestamp(table: $this->table_name, column: 'last_update', on_update: false, default: false);
		$this->dbforge->drop_table($this->table_name);
	}
}
