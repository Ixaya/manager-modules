<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * settings_value: one row per (scope, scope_key, key) — the database layers.
 * settings_audit: the trail of every write, with its own `down()`.
 */
class Migration_Settings_create extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(name: 'scope', type: MgrFieldType::VarChar, constraint: 16),
			...$this->field(name: 'scope_key', type: MgrFieldType::VarChar, constraint: 64),
			...$this->field(name: 'key', type: MgrFieldType::VarChar, constraint: 128),
			...$this->field(name: 'type', type: MgrFieldType::VarChar, constraint: 16),
			...$this->field(name: 'value', type: MgrFieldType::Text, nullable: true),
			...$this->field(name: 'created_at', type: MgrFieldType::Timestamp),
			...$this->field(name: 'updated_at', type: MgrFieldType::Timestamp),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('settings_value');

		// One value per key per scope: scope_key is '' global, the module name,
		// or the user id as a string, so no NULL takes part in the unique key.
		$this->add_index(table: 'settings_value', columns: ['scope', 'scope_key', 'key'], unique: true);
		$this->add_index(table: 'settings_value', columns: ['key']);

		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(name: 'key', type: MgrFieldType::VarChar, constraint: 128),
			...$this->field(name: 'scope', type: MgrFieldType::VarChar, constraint: 16),
			...$this->field(name: 'scope_key', type: MgrFieldType::VarChar, constraint: 64),
			...$this->field(name: 'actor_id', type: MgrFieldType::Int, unsigned: true, default: 0),
			...$this->field(name: 'old_value', type: MgrFieldType::Text, nullable: true),
			...$this->field(name: 'new_value', type: MgrFieldType::Text, nullable: true),
			...$this->field(name: 'changed_at', type: MgrFieldType::Timestamp),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('settings_audit');

		$this->add_index(table: 'settings_audit', columns: ['key']);
		$this->add_index(table: 'settings_audit', columns: ['changed_at']);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->drop_index(table: 'settings_audit', columns: ['changed_at']);
		$this->drop_index(table: 'settings_audit', columns: ['key']);
		$this->dbforge->drop_table('settings_audit');

		$this->drop_index(table: 'settings_value', columns: ['key']);
		$this->drop_index(table: 'settings_value', columns: ['scope', 'scope_key', 'key'], unique: true);
		$this->dbforge->drop_table('settings_value');

		$this->end_ddl_transaction();
	}
}
