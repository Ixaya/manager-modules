<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Atenda speakers: Speaker profiles per account and their role in each event; the person is not duplicated.
 *
 * One module, its own tables, foreign keys only inside the module: a
 * cross-module id is an indexed integer this migration does not constrain,
 * because the module order a migration run sees is alphabetical, not
 * dependency order (see ARCHITECTURE-ATENDA-V1.md, decision D-ATENDA-3).
 */
class Migration_Atenda_speakers extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		// atenda_speaker: Reusable profile per tenant. person_id points at atenda_registrations' person.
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
				nullable: true,
			),
			...$this->field(
				name: 'slug',
				type: MgrFieldType::VarChar,
				constraint: 96,
			),
			...$this->field(
				name: 'display_name',
				type: MgrFieldType::VarChar,
				constraint: 191,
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
			...$this->field(name: 'bio', type: MgrFieldType::Text, nullable: true),
			...$this->field(
				name: 'photo_url',
				type: MgrFieldType::VarChar,
				constraint: 255,
				nullable: true,
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'active',
				enum_values: ['active', 'hidden'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_speaker');

		$this->modify_field_timestamp(table: 'atenda_speaker', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_speaker', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_speaker', columns: ['account_id', 'slug'], unique: true);
		$this->add_index(table: 'atenda_speaker', columns: ['person_id']);

		// atenda_speaker_event: Which speaker appears at which event, and in what role.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'event_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'speaker_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'role',
				type: MgrFieldType::Enum,
				default: 'speaker',
				enum_values: ['keynote', 'speaker', 'panelist', 'moderator', 'host'],
			),
			...$this->field(
				name: 'is_featured',
				type: MgrFieldType::SmallInt,
				unsigned: true,
				default: 0,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_speaker_event');

		$this->modify_field_timestamp(table: 'atenda_speaker_event', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_speaker_event', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_speaker_event', columns: ['event_id', 'speaker_id'], unique: true);
		$this->add_foreign_key(
			table: 'atenda_speaker_event',
			column: 'speaker_id',
			ref_table: 'atenda_speaker',
			on_delete: 'RESTRICT',
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->modify_field_timestamp(table: 'atenda_speaker_event', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_speaker_event', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_speaker_event');
		$this->modify_field_timestamp(table: 'atenda_speaker', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_speaker', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_speaker');

		$this->end_ddl_transaction();
	}
}
