<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Atenda exhibitors: Exhibiting companies, their booth and the staff that mans it.
 *
 * One module, its own tables, foreign keys only inside the module: a
 * cross-module id is an indexed integer this migration does not constrain,
 * because the module order a migration run sees is alphabetical, not
 * dependency order (see ARCHITECTURE-ATENDA-V1.md, decision D-ATENDA-3).
 */
class Migration_Atenda_exhibitors extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		// atenda_exhibitor: An exhibiting company in one event.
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
		$this->dbforge->create_table('atenda_exhibitor');

		$this->modify_field_timestamp(table: 'atenda_exhibitor', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_exhibitor', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_exhibitor', columns: ['event_id', 'slug'], unique: true);

		// atenda_exhibitor_booth: The floor plan position: one booth per exhibitor, code unique per event.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'event_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'exhibitor_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'code',
				type: MgrFieldType::VarChar,
				constraint: 32,
			),
			...$this->field(
				name: 'area',
				type: MgrFieldType::VarChar,
				constraint: 64,
				nullable: true,
			),
			...$this->field(
				name: 'location',
				type: MgrFieldType::VarChar,
				constraint: 96,
				nullable: true,
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'reserved',
				enum_values: ['reserved', 'assigned', 'active'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_exhibitor_booth');

		$this->modify_field_timestamp(table: 'atenda_exhibitor_booth', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_exhibitor_booth', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_exhibitor_booth', columns: ['event_id', 'code'], unique: true);
		$this->add_index(table: 'atenda_exhibitor_booth', columns: ['exhibitor_id']);
		$this->add_foreign_key(
			table: 'atenda_exhibitor_booth',
			column: 'exhibitor_id',
			ref_table: 'atenda_exhibitor',
			on_delete: 'RESTRICT',
		);

		// atenda_exhibitor_staff: Who works the stand. person_id points at atenda_registrations' person.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'exhibitor_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'person_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'role',
				type: MgrFieldType::Enum,
				default: 'staff',
				enum_values: ['lead', 'staff'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_exhibitor_staff');

		$this->modify_field_timestamp(table: 'atenda_exhibitor_staff', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_exhibitor_staff', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_exhibitor_staff', columns: ['exhibitor_id', 'person_id'], unique: true);
		$this->add_index(table: 'atenda_exhibitor_staff', columns: ['person_id']);
		$this->add_foreign_key(
			table: 'atenda_exhibitor_staff',
			column: 'exhibitor_id',
			ref_table: 'atenda_exhibitor',
			on_delete: 'RESTRICT',
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->modify_field_timestamp(table: 'atenda_exhibitor_staff', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_exhibitor_staff', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_exhibitor_staff');
		$this->modify_field_timestamp(table: 'atenda_exhibitor_booth', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_exhibitor_booth', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_exhibitor_booth');
		$this->modify_field_timestamp(table: 'atenda_exhibitor', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_exhibitor', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_exhibitor');

		$this->end_ddl_transaction();
	}
}
