<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * One table, one row per seal, and the token kept in a binary column.
 *
 * `token` is BLOB (BYTEA on PostgreSQL) because the bytes the TSA signed are the
 * evidence: a text column, a JSON column or any normalising type would change
 * them. `digest` and `digest_algorithm` are what the token is checked against
 * on every read, and `token_sha256` lets an operator compare a stored seal with
 * a copy they kept elsewhere without reading the token.
 *
 * No foreign key to `user`: deleting a user must not delete the record that the
 * seal was requested by them.
 */
class Migration_Timestamp_seal extends MGR_Migration_builder
{
	protected string $table_name = 'timestamp_seal';

	public function up()
	{
		$this->start_ddl_transaction();

		$this->dbforge->add_field([
			...$this->field_id('id'),
			// VARCHAR and not CHAR: CHAR pads with spaces, and a padded hash never
			// compares equal to the digest it is supposed to be.
			...$this->field(name: 'digest', type: MgrFieldType::VarChar, constraint: 128),
			...$this->field(name: 'digest_algorithm', type: MgrFieldType::VarChar, constraint: 16),
			...$this->field(name: 'token', type: MgrFieldType::Blob),
			...$this->field(name: 'token_sha256', type: MgrFieldType::VarChar, constraint: 64),
			...$this->field(name: 'tsa_url', type: MgrFieldType::VarChar, constraint: 512),
			...$this->field(name: 'policy', type: MgrFieldType::VarChar, constraint: 191, nullable: true),
			...$this->field(name: 'created_at', type: MgrFieldType::DateTime),
			...$this->field(name: 'actor_id', type: MgrFieldType::Int, unsigned: true, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table($this->table_name);

		// The listing orders by date; the second index answers "the seals of one
		// actor, newest first", and the third "is this digest already sealed".
		$this->add_index(table: $this->table_name, columns: ['created_at']);
		$this->add_index(table: $this->table_name, columns: ['actor_id', 'created_at']);
		$this->add_index(table: $this->table_name, columns: ['digest']);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->drop_index(table: $this->table_name, columns: ['digest']);
		$this->drop_index(table: $this->table_name, columns: ['actor_id', 'created_at']);
		$this->drop_index(table: $this->table_name, columns: ['created_at']);
		$this->dbforge->drop_table($this->table_name);

		$this->end_ddl_transaction();
	}
}
