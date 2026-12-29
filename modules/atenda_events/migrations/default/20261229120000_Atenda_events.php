<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Atenda events: Tenant, event series and events: the spine every other Atenda module hangs from.
 *
 * One module, its own tables, foreign keys only inside the module: a
 * cross-module id is an indexed integer this migration does not constrain,
 * because the module order a migration run sees is alphabetical, not
 * dependency order (see ARCHITECTURE-ATENDA-V1.md, decision D-ATENDA-3).
 */
class Migration_Atenda_events extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		// atenda_account: The tenant: one company, one account, many events.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'slug',
				type: MgrFieldType::VarChar,
				constraint: 64,
				unique: true,
			),
			...$this->field(
				name: 'name',
				type: MgrFieldType::VarChar,
				constraint: 191,
			),
			...$this->field(
				name: 'timezone',
				type: MgrFieldType::VarChar,
				constraint: 64,
				default: 'UTC',
			),
			...$this->field(
				name: 'currency',
				type: MgrFieldType::Char,
				constraint: 3,
				default: 'EUR',
			),
			...$this->field(
				name: 'locale',
				type: MgrFieldType::VarChar,
				constraint: 10,
				default: 'en',
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'active',
				enum_values: ['active', 'suspended'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_account');

		$this->modify_field_timestamp(table: 'atenda_account', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_account', column: 'last_update', on_update: true);

		// atenda_account_user: which framework user reads and writes the tenant. One user, one tenant in v1.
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
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_account_user');

		$this->modify_field_timestamp(table: 'atenda_account_user', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_account_user', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_account_user', columns: ['user_id'], unique: true);
		$this->add_index(table: 'atenda_account_user', columns: ['account_id']);
		$this->add_foreign_key(
			table: 'atenda_account_user',
			column: 'account_id',
			ref_table: 'atenda_account',
			on_delete: 'CASCADE',
		);

		// atenda_event_series: A yearly congress belongs to a series; the people survive it.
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
				constraint: 191,
			),
			...$this->field(name: 'description', type: MgrFieldType::Text, nullable: true),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'draft',
				enum_values: ['draft', 'published', 'archived'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_event_series');

		$this->modify_field_timestamp(table: 'atenda_event_series', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_event_series', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_event_series', columns: ['account_id', 'slug'], unique: true);
		$this->add_foreign_key(
			table: 'atenda_event_series',
			column: 'account_id',
			ref_table: 'atenda_account',
			on_delete: 'RESTRICT',
		);

		// atenda_event: One occurrence: dates, venue, capacity, publication state.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'account_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'series_id',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(
				name: 'slug',
				type: MgrFieldType::VarChar,
				constraint: 96,
			),
			...$this->field(
				name: 'title',
				type: MgrFieldType::VarChar,
				constraint: 191,
			),
			...$this->field(
				name: 'summary',
				type: MgrFieldType::VarChar,
				constraint: 255,
				nullable: true,
			),
			...$this->field(name: 'description', type: MgrFieldType::Text, nullable: true),
			...$this->field(
				name: 'timezone',
				type: MgrFieldType::VarChar,
				constraint: 64,
				default: 'UTC',
			),
			...$this->field(name: 'starts_at', type: MgrFieldType::Timestamp),
			...$this->field(name: 'ends_at', type: MgrFieldType::Timestamp),
			...$this->field(
				name: 'venue_name',
				type: MgrFieldType::VarChar,
				constraint: 191,
				nullable: true,
			),
			...$this->field(
				name: 'venue_address',
				type: MgrFieldType::VarChar,
				constraint: 255,
				nullable: true,
			),
			...$this->field(
				name: 'capacity',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'draft',
				enum_values: ['draft', 'published', 'archived'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_event');

		$this->modify_field_timestamp(table: 'atenda_event', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_event', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_event', columns: ['account_id', 'slug'], unique: true);
		$this->add_index(table: 'atenda_event', columns: ['status', 'starts_at']);
		$this->add_foreign_key(
			table: 'atenda_event',
			column: 'account_id',
			ref_table: 'atenda_account',
			on_delete: 'RESTRICT',
		);
		$this->add_foreign_key(
			table: 'atenda_event',
			column: 'series_id',
			ref_table: 'atenda_event_series',
			on_delete: 'RESTRICT',
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		// atenda_registrations declares the keys that make these tables parents:
		// roll that module back first or this drop is refused by the database.
		$this->start_ddl_transaction();

		$this->modify_field_timestamp(table: 'atenda_event', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_event', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_event');
		$this->modify_field_timestamp(table: 'atenda_event_series', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_event_series', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_event_series');
		$this->modify_field_timestamp(table: 'atenda_account_user', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_account_user', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_account_user');
		$this->modify_field_timestamp(table: 'atenda_account', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_account', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_account');

		$this->end_ddl_transaction();
	}
}
