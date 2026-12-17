<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Removes the `passkey_second_factor` table 0.1.1 created and nothing used.
 *
 * The second-factor ticket is a row of `passkey_challenge` with
 * `purpose = 'second_factor'` (`Passkey_challenge::issue_ticket()` inserts it,
 * `claim_ticket()` claims it once). The separate table was never read or
 * written, so it is dropped here instead of being left behind on installations
 * that already ran the 0.1.1 migrations.
 *
 * Additive on purpose: 0.1.1's files stay as published history, so a fresh
 * installation replays create-table/create-table/drop-table and an existing
 * one only runs this last step.
 */
class Migration_Passkeys_drop_second_factor extends MGR_Migration_builder
{
	protected $table_name = 'passkey_second_factor';

	public function up()
	{
		// list_tables() caches the catalog for the whole process and the runner
		// reads it while it creates its own tracking tables, so invalidate it: the
		// guard must answer what the database holds now. unset(), not [] — an empty
		// array is still a cache hit and would hide the table forever.
		unset($this->db->data_cache['table_names']);

		if ($this->db->table_exists($this->table_name) === false)
		{
			return;
		}

		// if_exists as well: the table list is per database, this is per schema.
		$this->dbforge->drop_table($this->table_name, true);
	}

	public function down()
	{
		// Restores the 0.1.1 shape, so a downgrade lands on the schema 0.1.1
		// shipped. Nothing reads the table, then or now.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(name: 'user_id', type: MgrFieldType::Int, unsigned: true),
			...$this->field(name: 'token_hash', type: MgrFieldType::Char, constraint: 64),
			...$this->field(name: 'expires_at', type: MgrFieldType::Timestamp, nullable: false),
			...$this->field(name: 'consumed_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: false),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table($this->table_name);

		$this->add_index(table: $this->table_name, columns: 'token_hash', unique: true);
		$this->add_index(table: $this->table_name, columns: 'user_id');

		$this->modify_field_timestamp(table: $this->table_name, column: 'create_date', on_update: false);
	}
}
