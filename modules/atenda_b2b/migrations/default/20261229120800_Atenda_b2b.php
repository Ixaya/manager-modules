<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Atenda B2B: Opt-in attendee matching and the one-to-one conversations it enables.
 *
 * One module, its own tables, foreign keys only inside the module: a
 * cross-module id is an indexed integer this migration does not constrain,
 * because the module order a migration run sees is alphabetical, not
 * dependency order (see ARCHITECTURE-ATENDA-V1.md, decision D-ATENDA-3).
 */
class Migration_Atenda_b2b extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		// atenda_b2b_optin: Nobody is matchable without this row: privacy is the default, not the setting.
		$this->dbforge->add_field([
			...$this->field_id('id'),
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
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'open',
				enum_values: ['open', 'closed'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_b2b_optin');

		$this->modify_field_timestamp(table: 'atenda_b2b_optin', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_b2b_optin', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_b2b_optin', columns: ['event_id', 'person_id'], unique: true);

		// atenda_conversation: One thread per pair per event; person_low_id < person_high_id by construction.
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
				name: 'person_low_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'person_high_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'open',
				enum_values: ['open', 'archived', 'blocked'],
			),
			...$this->field(name: 'last_message_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_conversation');

		$this->modify_field_timestamp(table: 'atenda_conversation', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_conversation', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_conversation', columns: ['event_id', 'person_low_id', 'person_high_id'], unique: true);
		$this->add_index(table: 'atenda_conversation', columns: ['person_high_id']);

		// atenda_message: The messages of a thread, append-only.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'conversation_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'sender_person_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(name: 'body', type: MgrFieldType::Text),
			...$this->field(name: 'sent_at', type: MgrFieldType::Timestamp),
			...$this->field(name: 'read_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_message');

		$this->modify_field_timestamp(table: 'atenda_message', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_message', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_message', columns: ['conversation_id', 'sent_at']);
		$this->add_foreign_key(
			table: 'atenda_message',
			column: 'conversation_id',
			ref_table: 'atenda_conversation',
			on_delete: 'RESTRICT',
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->modify_field_timestamp(table: 'atenda_message', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_message', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_message');
		$this->modify_field_timestamp(table: 'atenda_conversation', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_conversation', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_conversation');
		$this->modify_field_timestamp(table: 'atenda_b2b_optin', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_b2b_optin', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_b2b_optin');

		$this->end_ddl_transaction();
	}
}
