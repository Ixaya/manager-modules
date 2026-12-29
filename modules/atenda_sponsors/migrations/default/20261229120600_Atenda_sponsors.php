<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Atenda sponsors: Sponsors per event, their tier and the benefits delivered to each of them.
 *
 * One module, its own tables, foreign keys only inside the module: a
 * cross-module id is an indexed integer this migration does not constrain,
 * because the module order a migration run sees is alphabetical, not
 * dependency order (see ARCHITECTURE-ATENDA-V1.md, decision D-ATENDA-3).
 */
class Migration_Atenda_sponsors extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		// atenda_sponsor: A sponsoring company in one event.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'account_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'event_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'name',
				type: MgrFieldType::VarChar,
				constraint: 191,
			),
			...$this->field(
				name: 'slug',
				type: MgrFieldType::VarChar,
				constraint: 96,
			),
			...$this->field(
				name: 'tier',
				type: MgrFieldType::VarChar,
				constraint: 64,
			),
			...$this->field(
				name: 'logo_url',
				type: MgrFieldType::VarChar,
				constraint: 255,
				nullable: true,
			),
			...$this->field(
				name: 'website',
				type: MgrFieldType::VarChar,
				constraint: 255,
				nullable: true,
			),
			...$this->field(name: 'description', type: MgrFieldType::Text, nullable: true),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'invited',
				enum_values: ['invited', 'confirmed', 'active', 'declined'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_sponsor');

		$this->modify_field_timestamp(table: 'atenda_sponsor', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_sponsor', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_sponsor', columns: ['event_id', 'slug'], unique: true);

		// atenda_sponsor_benefit: What was promised and how much of it is delivered.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'sponsor_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'title',
				type: MgrFieldType::VarChar,
				constraint: 191,
			),
			...$this->field(
				name: 'quantity',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(
				name: 'delivered',
				type: MgrFieldType::Int,
				unsigned: true,
				default: 0,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_sponsor_benefit');

		$this->modify_field_timestamp(table: 'atenda_sponsor_benefit', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_sponsor_benefit', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_sponsor_benefit', columns: ['sponsor_id']);
		$this->add_foreign_key(
			table: 'atenda_sponsor_benefit',
			column: 'sponsor_id',
			ref_table: 'atenda_sponsor',
			on_delete: 'RESTRICT',
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->modify_field_timestamp(table: 'atenda_sponsor_benefit', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_sponsor_benefit', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_sponsor_benefit');
		$this->modify_field_timestamp(table: 'atenda_sponsor', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_sponsor', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_sponsor');

		$this->end_ddl_transaction();
	}
}
