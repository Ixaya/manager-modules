<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Atenda registrations: The person directory per tenant and the registration of that person to one event.
 *
 * One module, its own tables. Foreign keys stay inside the module except the two
 * whose parent atenda_events creates first (account, event): the runner visits
 * atenda_events before this module, so they are declarable (D-ATENDA-3, revised).
 */
class Migration_Atenda_registrations extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		// atenda_person: Who someone is, per tenant. Survives every event: the multi-event promise.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'account_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'user_id',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(
				name: 'email',
				type: MgrFieldType::VarChar,
				constraint: 191,
				case_insensitive: true,
			),
			...$this->field(
				name: 'first_name',
				type: MgrFieldType::VarChar,
				constraint: 96,
			),
			...$this->field(
				name: 'last_name',
				type: MgrFieldType::VarChar,
				constraint: 96,
				nullable: true,
			),
			...$this->field(
				name: 'company',
				type: MgrFieldType::VarChar,
				constraint: 191,
				nullable: true,
			),
			...$this->field(
				name: 'job_title',
				type: MgrFieldType::VarChar,
				constraint: 191,
				nullable: true,
			),
			...$this->field(
				name: 'phone',
				type: MgrFieldType::VarChar,
				constraint: 32,
				nullable: true,
			),
			...$this->field(
				name: 'locale',
				type: MgrFieldType::VarChar,
				constraint: 10,
				nullable: true,
			),
			...$this->field(
				name: 'opt_in',
				type: MgrFieldType::SmallInt,
				unsigned: true,
				default: 0,
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'active',
				enum_values: ['active', 'anonymized'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_person');

		$this->modify_field_timestamp(table: 'atenda_person', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_person', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_person', columns: ['account_id', 'email'], unique: true);
		$this->add_index(table: 'atenda_person', columns: ['user_id']);
		// The tenant entity is created by atenda_events, which the runner visits first.
		$this->add_foreign_key(
			table: 'atenda_person',
			column: 'account_id',
			ref_table: 'atenda_account',
			on_delete: 'RESTRICT',
		);

		// atenda_registration: A person's participation in ONE event. ticket_type_id points at atenda_tickets.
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
				name: 'person_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'ticket_type_id',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'pending',
				enum_values: ['pending', 'confirmed', 'cancelled', 'checked_in'],
			),
			...$this->field(
				name: 'source',
				type: MgrFieldType::Enum,
				default: 'public',
				enum_values: ['public', 'admin', 'import', 'invitation'],
			),
			...$this->field(name: 'registered_at', type: MgrFieldType::Timestamp),
			...$this->field(name: 'checked_in_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(
				name: 'notes',
				type: MgrFieldType::VarChar,
				constraint: 255,
				nullable: true,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_registration');

		$this->modify_field_timestamp(table: 'atenda_registration', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_registration', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_registration', columns: ['event_id', 'person_id'], unique: true);
		$this->add_index(table: 'atenda_registration', columns: ['event_id', 'status']);
		$this->add_index(table: 'atenda_registration', columns: ['person_id']);
		$this->add_foreign_key(
			table: 'atenda_registration',
			column: 'person_id',
			ref_table: 'atenda_person',
			on_delete: 'RESTRICT',
		);
		$this->add_foreign_key(
			table: 'atenda_registration',
			column: 'event_id',
			ref_table: 'atenda_event',
			on_delete: 'RESTRICT',
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->modify_field_timestamp(table: 'atenda_registration', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_registration', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_registration');
		$this->modify_field_timestamp(table: 'atenda_person', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_person', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_person');

		$this->end_ddl_transaction();
	}
}
