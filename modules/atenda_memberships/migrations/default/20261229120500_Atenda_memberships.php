<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Atenda memberships: Membership levels per tenant and the membership a person holds.
 *
 * One module, its own tables, foreign keys only inside the module: a
 * cross-module id is an indexed integer this migration does not constrain,
 * because the module order a migration run sees is alphabetical, not
 * dependency order (see ARCHITECTURE-ATENDA-V1.md, decision D-ATENDA-3).
 */
class Migration_Atenda_memberships extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		// atenda_membership_level: What a level grants: rank and the benefits document.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'account_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'slug',
				type: MgrFieldType::VarChar,
				constraint: 64,
			),
			...$this->field(
				name: 'title',
				type: MgrFieldType::VarChar,
				constraint: 96,
			),
			...$this->field(name: 'rank', type: MgrFieldType::Int, default: 0),
			...$this->field(
				name: 'price',
				type: MgrFieldType::Decimal,
				default: 0,
				precision: 10,
				scale: 2,
			),
			...$this->field(
				name: 'currency',
				type: MgrFieldType::Char,
				constraint: 3,
				default: 'EUR',
			),
			...$this->field(name: 'benefits', type: MgrFieldType::Json, nullable: true),
			...$this->field(
				name: 'color',
				type: MgrFieldType::Char,
				constraint: 7,
				nullable: true,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_membership_level');

		$this->modify_field_timestamp(table: 'atenda_membership_level', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_membership_level', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_membership_level', columns: ['account_id', 'slug'], unique: true);

		// atenda_membership: A person's current standing. person_id points at atenda_registrations' person.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'account_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'person_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'level_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'pending',
				enum_values: ['pending', 'active', 'expired', 'cancelled'],
			),
			...$this->field(name: 'starts_at', type: MgrFieldType::Timestamp),
			...$this->field(name: 'ends_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(
				name: 'issued_by',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_membership');

		$this->modify_field_timestamp(table: 'atenda_membership', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_membership', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_membership', columns: ['person_id', 'status']);
		$this->add_foreign_key(
			table: 'atenda_membership',
			column: 'level_id',
			ref_table: 'atenda_membership_level',
			on_delete: 'RESTRICT',
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->modify_field_timestamp(table: 'atenda_membership', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_membership', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_membership');
		$this->modify_field_timestamp(table: 'atenda_membership_level', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_membership_level', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_membership_level');

		$this->end_ddl_transaction();
	}
}
