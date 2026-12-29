<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Atenda payments: Per-tenant gateways with encrypted credentials, the orders and the gateway payments.
 *
 * One module, its own tables, foreign keys only inside the module: a
 * cross-module id is an indexed integer this migration does not constrain,
 * because the module order a migration run sees is alphabetical, not
 * dependency order (see ARCHITECTURE-ATENDA-V1.md, decision D-ATENDA-3).
 */
class Migration_Atenda_payments extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		// atenda_gateway: The client's gateway: the ciphertext column never leaves the server, never the API.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'account_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(name: 'provider', type: MgrFieldType::Enum, enum_values: ['stripe', 'mercadopago']),
			...$this->field(
				name: 'mode',
				type: MgrFieldType::Enum,
				default: 'test',
				enum_values: ['test', 'live'],
			),
			...$this->field(name: 'credentials_ciphertext', type: MgrFieldType::Text, nullable: true),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'disabled',
				enum_values: ['active', 'disabled'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_gateway');

		$this->modify_field_timestamp(table: 'atenda_gateway', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_gateway', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_gateway', columns: ['account_id', 'provider', 'mode'], unique: true);

		// atenda_order: What a registration owes. registration_id points at atenda_registrations.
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
				name: 'registration_id',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(
				name: 'gateway_id',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(
				name: 'currency',
				type: MgrFieldType::Char,
				constraint: 3,
				default: 'EUR',
			),
			...$this->field(
				name: 'subtotal',
				type: MgrFieldType::Decimal,
				default: 0,
				precision: 10,
				scale: 2,
			),
			...$this->field(
				name: 'total',
				type: MgrFieldType::Decimal,
				default: 0,
				precision: 10,
				scale: 2,
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'pending',
				enum_values: ['pending', 'paid', 'failed', 'refunded', 'cancelled'],
			),
			...$this->field(
				name: 'external_id',
				type: MgrFieldType::VarChar,
				constraint: 191,
				nullable: true,
			),
			...$this->field(name: 'paid_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_order');

		$this->modify_field_timestamp(table: 'atenda_order', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_order', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_order', columns: ['event_id', 'status']);
		$this->add_index(table: 'atenda_order', columns: ['registration_id']);
		$this->add_foreign_key(
			table: 'atenda_order',
			column: 'gateway_id',
			ref_table: 'atenda_gateway',
			on_delete: 'RESTRICT',
		);

		// atenda_payment: The gateway's own record of a payment attempt, raw payload included.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'order_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'provider_payment_id',
				type: MgrFieldType::VarChar,
				constraint: 191,
				nullable: true,
			),
			...$this->field(
				name: 'amount',
				type: MgrFieldType::Decimal,
				default: 0,
				precision: 10,
				scale: 2,
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'created',
				enum_values: ['created', 'authorized', 'captured', 'failed', 'refunded'],
			),
			...$this->field(name: 'raw', type: MgrFieldType::Json, nullable: true),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_payment');

		$this->modify_field_timestamp(table: 'atenda_payment', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_payment', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_payment', columns: ['order_id']);
		$this->add_foreign_key(
			table: 'atenda_payment',
			column: 'order_id',
			ref_table: 'atenda_order',
			on_delete: 'RESTRICT',
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->modify_field_timestamp(table: 'atenda_payment', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_payment', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_payment');
		$this->modify_field_timestamp(table: 'atenda_order', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_order', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_order');
		$this->modify_field_timestamp(table: 'atenda_gateway', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_gateway', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_gateway');

		$this->end_ddl_transaction();
	}
}
