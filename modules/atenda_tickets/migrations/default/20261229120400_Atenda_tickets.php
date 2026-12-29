<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Atenda tickets: Ticket types per event and the issued ticket — the QR code and its scan log.
 *
 * One module, its own tables, foreign keys only inside the module: a
 * cross-module id is an indexed integer this migration does not constrain,
 * because the module order a migration run sees is alphabetical, not
 * dependency order (see ARCHITECTURE-ATENDA-V1.md, decision D-ATENDA-3).
 */
class Migration_Atenda_tickets extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		// atenda_ticket_type: What can be bought or granted: price, capacity, sales window.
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
				name: 'slug',
				type: MgrFieldType::VarChar,
				constraint: 64,
			),
			...$this->field(
				name: 'title',
				type: MgrFieldType::VarChar,
				constraint: 191,
			),
			...$this->field(name: 'description', type: MgrFieldType::Text, nullable: true),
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
			...$this->field(
				name: 'is_complimentary',
				type: MgrFieldType::SmallInt,
				unsigned: true,
				default: 0,
			),
			...$this->field(
				name: 'requires_approval',
				type: MgrFieldType::SmallInt,
				unsigned: true,
				default: 0,
			),
			...$this->field(
				name: 'capacity',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(name: 'sales_start', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'sales_end', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'draft',
				enum_values: ['draft', 'on_sale', 'paused', 'sold_out', 'closed'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_ticket_type');

		$this->modify_field_timestamp(table: 'atenda_ticket_type', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_ticket_type', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_ticket_type', columns: ['event_id', 'slug'], unique: true);

		// atenda_ticket: One issued ticket. code is the QR payload; registration_id points at atenda_registrations.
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
				name: 'ticket_type_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'registration_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'code',
				type: MgrFieldType::VarChar,
				constraint: 64,
				unique: true,
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'issued',
				enum_values: ['issued', 'checked_in', 'void', 'transferred'],
			),
			...$this->field(name: 'issued_at', type: MgrFieldType::Timestamp),
			...$this->field(name: 'checked_in_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(
				name: 'checked_in_by',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_ticket');

		$this->modify_field_timestamp(table: 'atenda_ticket', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_ticket', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_ticket', columns: ['event_id', 'status']);
		$this->add_index(table: 'atenda_ticket', columns: ['registration_id']);
		$this->add_foreign_key(
			table: 'atenda_ticket',
			column: 'ticket_type_id',
			ref_table: 'atenda_ticket_type',
			on_delete: 'RESTRICT',
		);

		// atenda_ticket_scan: Every scan attempt, including the rejected ones: the door needs the trail.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'ticket_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(name: 'result', type: MgrFieldType::Enum, enum_values: ['ok', 'duplicate', 'invalid', 'void']),
			...$this->field(name: 'scanned_at', type: MgrFieldType::Timestamp),
			...$this->field(
				name: 'scanned_by',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(
				name: 'device',
				type: MgrFieldType::VarChar,
				constraint: 64,
				nullable: true,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_ticket_scan');

		$this->modify_field_timestamp(table: 'atenda_ticket_scan', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_ticket_scan', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_ticket_scan', columns: ['ticket_id', 'scanned_at']);
		$this->add_foreign_key(
			table: 'atenda_ticket_scan',
			column: 'ticket_id',
			ref_table: 'atenda_ticket',
			on_delete: 'RESTRICT',
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->modify_field_timestamp(table: 'atenda_ticket_scan', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_ticket_scan', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_ticket_scan');
		$this->modify_field_timestamp(table: 'atenda_ticket', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_ticket', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_ticket');
		$this->modify_field_timestamp(table: 'atenda_ticket_type', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_ticket_type', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_ticket_type');

		$this->end_ddl_transaction();
	}
}
