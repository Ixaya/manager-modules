<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Atenda notifications: Notification campaigns, their per-person deliveries and series subscriptions.
 *
 * One module, its own tables, foreign keys only inside the module: a
 * cross-module id is an indexed integer this migration does not constrain,
 * because the module order a migration run sees is alphabetical, not
 * dependency order (see ARCHITECTURE-ATENDA-V1.md, decision D-ATENDA-3).
 */
class Migration_Atenda_notifications extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		// atenda_notification: A campaign: what is said, to which audience, and when.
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
				nullable: true,
			),
			...$this->field(
				name: 'series_id',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(
				name: 'topic',
				type: MgrFieldType::VarChar,
				constraint: 64,
			),
			...$this->field(
				name: 'title',
				type: MgrFieldType::VarChar,
				constraint: 191,
			),
			...$this->field(name: 'body', type: MgrFieldType::Text),
			...$this->field(
				name: 'channel',
				type: MgrFieldType::Enum,
				default: 'email',
				enum_values: ['email', 'push', 'inapp'],
			),
			...$this->field(
				name: 'audience',
				type: MgrFieldType::Enum,
				default: 'registrations',
				enum_values: ['all', 'registrations', 'members', 'sponsors', 'exhibitors'],
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'draft',
				enum_values: ['draft', 'scheduled', 'sending', 'sent', 'failed'],
			),
			...$this->field(name: 'scheduled_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'sent_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(
				name: 'created_by',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_notification');

		$this->modify_field_timestamp(table: 'atenda_notification', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_notification', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_notification', columns: ['status', 'scheduled_at']);

		// atenda_notification_delivery: One row per person and channel: what was sent, to whom, and what failed.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'notification_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'person_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'channel',
				type: MgrFieldType::Enum,
				default: 'email',
				enum_values: ['email', 'push', 'inapp'],
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'queued',
				enum_values: ['queued', 'sent', 'failed', 'skipped'],
			),
			...$this->field(name: 'sent_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(
				name: 'error',
				type: MgrFieldType::VarChar,
				constraint: 255,
				nullable: true,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_notification_delivery');

		$this->modify_field_timestamp(table: 'atenda_notification_delivery', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_notification_delivery', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_notification_delivery', columns: ['notification_id', 'person_id', 'channel'], unique: true);
		$this->add_index(table: 'atenda_notification_delivery', columns: ['person_id']);
		$this->add_foreign_key(
			table: 'atenda_notification_delivery',
			column: 'notification_id',
			ref_table: 'atenda_notification',
			on_delete: 'RESTRICT',
		);

		// atenda_notification_subscription: Per-person opt-in per series and topic: publishing the next event does not spam.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'person_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'series_id',
				type: MgrFieldType::Int,
				unsigned: true,
				default: 0,
			),
			...$this->field(
				name: 'topic',
				type: MgrFieldType::VarChar,
				constraint: 64,
			),
			...$this->field(
				name: 'channel',
				type: MgrFieldType::Enum,
				default: 'email',
				enum_values: ['email', 'push', 'inapp'],
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'active',
				enum_values: ['active', 'unsubscribed'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_notification_subscription');

		$this->modify_field_timestamp(table: 'atenda_notification_subscription', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_notification_subscription', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_notification_subscription', columns: ['person_id', 'series_id', 'topic', 'channel'], unique: true);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->modify_field_timestamp(table: 'atenda_notification_subscription', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_notification_subscription', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_notification_subscription');
		$this->modify_field_timestamp(table: 'atenda_notification_delivery', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_notification_delivery', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_notification_delivery');
		$this->modify_field_timestamp(table: 'atenda_notification', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_notification', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_notification');

		$this->end_ddl_transaction();
	}
}
