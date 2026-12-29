<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Atenda agenda: Rooms, tracks, sessions, who speaks in them and which registration reserved a seat.
 *
 * One module, its own tables, foreign keys only inside the module: a
 * cross-module id is an indexed integer this migration does not constrain,
 * because the module order a migration run sees is alphabetical, not
 * dependency order (see ARCHITECTURE-ATENDA-V1.md, decision D-ATENDA-3).
 */
class Migration_Atenda_agenda extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		// atenda_room: A physical room of one event.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'event_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'name',
				type: MgrFieldType::VarChar,
				constraint: 96,
			),
			...$this->field(
				name: 'capacity',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_room');

		$this->modify_field_timestamp(table: 'atenda_room', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_room', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_room', columns: ['event_id', 'name'], unique: true);

		// atenda_track: A thematic track of one event.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'event_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'name',
				type: MgrFieldType::VarChar,
				constraint: 96,
			),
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
		$this->dbforge->create_table('atenda_track');

		$this->modify_field_timestamp(table: 'atenda_track', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_track', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_track', columns: ['event_id', 'name'], unique: true);

		// atenda_session: The agenda slot: when, where, with how many seats.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'event_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'room_id',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(
				name: 'track_id',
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
			...$this->field(name: 'description', type: MgrFieldType::Text, nullable: true),
			...$this->field(name: 'starts_at', type: MgrFieldType::Timestamp),
			...$this->field(name: 'ends_at', type: MgrFieldType::Timestamp),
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
				enum_values: ['draft', 'scheduled', 'published', 'cancelled'],
			),
			...$this->field(
				name: 'is_public',
				type: MgrFieldType::SmallInt,
				unsigned: true,
				default: 1,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_session');

		$this->modify_field_timestamp(table: 'atenda_session', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_session', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_session', columns: ['event_id', 'slug'], unique: true);
		$this->add_index(table: 'atenda_session', columns: ['event_id', 'starts_at']);
		$this->add_foreign_key(
			table: 'atenda_session',
			column: 'room_id',
			ref_table: 'atenda_room',
			on_delete: 'RESTRICT',
		);
		$this->add_foreign_key(
			table: 'atenda_session',
			column: 'track_id',
			ref_table: 'atenda_track',
			on_delete: 'RESTRICT',
		);

		// atenda_session_speaker: Session line-up. speaker_id points at atenda_speakers.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'session_id',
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
				enum_values: ['keynote', 'speaker', 'panelist', 'moderator'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_session_speaker');

		$this->modify_field_timestamp(table: 'atenda_session_speaker', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_session_speaker', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_session_speaker', columns: ['session_id', 'speaker_id'], unique: true);
		$this->add_index(table: 'atenda_session_speaker', columns: ['speaker_id']);
		$this->add_foreign_key(
			table: 'atenda_session_speaker',
			column: 'session_id',
			ref_table: 'atenda_session',
			on_delete: 'RESTRICT',
		);

		// atenda_session_attendance: Seat reserved by a registration. registration_id points at atenda_registrations.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'session_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'registration_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'reserved',
				enum_values: ['reserved', 'cancelled', 'attended', 'no_show'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_session_attendance');

		$this->modify_field_timestamp(table: 'atenda_session_attendance', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_session_attendance', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_session_attendance', columns: ['session_id', 'registration_id'], unique: true);
		$this->add_index(table: 'atenda_session_attendance', columns: ['registration_id']);
		$this->add_foreign_key(
			table: 'atenda_session_attendance',
			column: 'session_id',
			ref_table: 'atenda_session',
			on_delete: 'RESTRICT',
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->modify_field_timestamp(table: 'atenda_session_attendance', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_session_attendance', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_session_attendance');
		$this->modify_field_timestamp(table: 'atenda_session_speaker', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_session_speaker', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_session_speaker');
		$this->modify_field_timestamp(table: 'atenda_session', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_session', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_session');
		$this->modify_field_timestamp(table: 'atenda_track', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_track', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_track');
		$this->modify_field_timestamp(table: 'atenda_room', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_room', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_room');

		$this->end_ddl_transaction();
	}
}
