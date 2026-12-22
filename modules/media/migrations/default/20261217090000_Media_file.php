<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * One row per stored file: the server's own storage name and URI, the name a
 * human sees, and what the bytes actually were when they arrived.
 */
class Migration_Media_file extends MGR_Migration_builder
{
	protected string $table_name = 'media_file';

	public function up()
	{
		$this->start_ddl_transaction();

		$this->dbforge->add_field([
			...$this->field_id('id'),
			// What the URL carries: never the name, never a sequential id.
			...$this->field(name: 'token', type: MgrFieldType::VarChar, constraint: 40),
			...$this->field(name: 'folder', type: MgrFieldType::VarChar, constraint: 100),
			...$this->field(name: 'name', type: MgrFieldType::VarChar, constraint: 190),
			...$this->field(name: 'storage_name', type: MgrFieldType::VarChar, constraint: 100),
			...$this->field(name: 'storage_uri', type: MgrFieldType::VarChar, constraint: 400),
			...$this->field(name: 'mime', type: MgrFieldType::VarChar, constraint: 120),
			...$this->field(name: 'size_bytes', type: MgrFieldType::BigInt, unsigned: true),
			...$this->field(name: 'width', type: MgrFieldType::Int, unsigned: true, nullable: true),
			...$this->field(name: 'height', type: MgrFieldType::Int, unsigned: true, nullable: true),
			...$this->field(name: 'scope', type: MgrFieldType::VarChar, constraint: 50, default: 'default'),
			...$this->field(name: 'tags', type: MgrFieldType::VarChar, constraint: 255, nullable: true),
			...$this->field(name: 'uploader_id', type: MgrFieldType::Int, unsigned: true, nullable: true),
			...$this->field(name: 'created_at', type: MgrFieldType::Timestamp),
			...$this->field(name: 'updated_at', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table($this->table_name);

		$this->add_index(table: $this->table_name, columns: ['token'], unique: true);
		$this->add_index(table: $this->table_name, columns: ['scope', 'folder']);
		$this->add_index(table: $this->table_name, columns: ['uploader_id']);
		$this->add_foreign_key(
			table: $this->table_name,
			column: 'uploader_id',
			ref_table: 'user',
			on_delete: 'SET NULL'
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->drop_foreign_key($this->table_name, 'uploader_id');
		$this->drop_index(table: $this->table_name, columns: ['uploader_id']);
		$this->drop_index(table: $this->table_name, columns: ['scope', 'folder']);
		$this->drop_index(table: $this->table_name, columns: ['token'], unique: true);
		$this->dbforge->drop_table($this->table_name);

		$this->end_ddl_transaction();
	}
}
