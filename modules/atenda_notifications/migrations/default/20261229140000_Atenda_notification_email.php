<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Atenda notifications, second migration: the outbound email pipeline.
 *
 * Four tables, foreign keys only inside this module (D-ATENDA-3):
 *
 *   atenda_email_sender       one row per tenant: the address its mail leaves
 *                             from, the domain it must match, and whether DNS
 *                             proves that domain signs and authorises it.
 *   atenda_email_message      the queue: one row per (event, recipient, purpose)
 *                             enforced by a unique idempotency key, so a retried
 *                             event cannot produce a second email.
 *   atenda_email_log          append-only trail: every attempt, every verdict,
 *                             never updated.
 *   atenda_email_suppression  addresses that must not be written to again, and
 *                             why (hard bounce, complaint, opt-out).
 */
class Migration_Atenda_notification_email extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		// atenda_email_sender: the sender identity of one tenant.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'account_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'domain',
				type: MgrFieldType::VarChar,
				constraint: 191,
			),
			...$this->field(
				name: 'from_email',
				type: MgrFieldType::VarChar,
				constraint: 191,
			),
			...$this->field(
				name: 'from_name',
				type: MgrFieldType::VarChar,
				constraint: 191,
			),
			...$this->field(
				name: 'reply_to',
				type: MgrFieldType::VarChar,
				constraint: 191,
				nullable: true,
			),
			...$this->field(
				name: 'provider',
				type: MgrFieldType::Enum,
				default: 'smtp',
				enum_values: ['smtp'],
			),
			...$this->field(
				name: 'dkim_selector',
				type: MgrFieldType::VarChar,
				constraint: 64,
				nullable: true,
			),
			...$this->field(
				name: 'is_verified',
				type: MgrFieldType::SmallInt,
				unsigned: true,
				default: 0,
			),
			...$this->field(name: 'checked_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'check_report', type: MgrFieldType::Text, nullable: true),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_email_sender');

		$this->modify_field_timestamp(table: 'atenda_email_sender', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_email_sender', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_email_sender', columns: ['account_id'], unique: true);

		// atenda_email_message: the queue. body_html/body_text are rendered at
		// enqueue time so a retry sends the same bytes it planned to send.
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
				name: 'event_id',
				type: MgrFieldType::Int,
				unsigned: true,
				default: 0,
			),
			...$this->field(
				name: 'notification_id',
				type: MgrFieldType::Int,
				unsigned: true,
				default: 0,
			),
			...$this->field(
				name: 'kind',
				type: MgrFieldType::Enum,
				default: 'registration_confirmation',
				enum_values: [
					'registration_confirmation',
					'ticket_delivery',
					'agenda_change',
					'event_reminder',
				],
			),
			...$this->field(
				name: 'is_essential',
				type: MgrFieldType::SmallInt,
				unsigned: true,
				default: 0,
			),
			...$this->field(
				name: 'recipient_email',
				type: MgrFieldType::VarChar,
				constraint: 191,
			),
			...$this->field(
				name: 'recipient_name',
				type: MgrFieldType::VarChar,
				constraint: 191,
				nullable: true,
			),
			...$this->field(
				name: 'from_email',
				type: MgrFieldType::VarChar,
				constraint: 191,
			),
			...$this->field(
				name: 'from_name',
				type: MgrFieldType::VarChar,
				constraint: 191,
				nullable: true,
			),
			...$this->field(
				name: 'reply_to',
				type: MgrFieldType::VarChar,
				constraint: 191,
				nullable: true,
			),
			...$this->field(
				name: 'subject',
				type: MgrFieldType::VarChar,
				constraint: 255,
			),
			...$this->field(name: 'body_html', type: MgrFieldType::Text),
			...$this->field(name: 'body_text', type: MgrFieldType::Text, nullable: true),
			...$this->field(
				name: 'context',
				type: MgrFieldType::VarChar,
				constraint: 191,
				nullable: true,
			),
			...$this->field(
				name: 'qr_payload',
				type: MgrFieldType::VarChar,
				constraint: 500,
				nullable: true,
			),
			...$this->field(
				name: 'idempotency_key',
				type: MgrFieldType::Char,
				constraint: 64,
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'queued',
				enum_values: ['queued', 'sending', 'sent', 'failed', 'bounced', 'suppressed'],
			),
			...$this->field(
				name: 'attempts',
				type: MgrFieldType::SmallInt,
				unsigned: true,
				default: 0,
			),
			...$this->field(
				name: 'max_attempts',
				type: MgrFieldType::SmallInt,
				unsigned: true,
				default: 3,
			),
			...$this->field(name: 'next_attempt_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(
				name: 'last_error',
				type: MgrFieldType::VarChar,
				constraint: 255,
				nullable: true,
			),
			...$this->field(
				name: 'provider_message_id',
				type: MgrFieldType::VarChar,
				constraint: 191,
				nullable: true,
			),
			...$this->field(name: 'sent_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_email_message');

		$this->modify_field_timestamp(table: 'atenda_email_message', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_email_message', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_email_message', columns: ['idempotency_key'], unique: true);
		$this->add_index(table: 'atenda_email_message', columns: ['status', 'next_attempt_at']);
		$this->add_index(table: 'atenda_email_message', columns: ['recipient_email']);

		// atenda_email_log: append-only, one row per thing that happened.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'message_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'type',
				type: MgrFieldType::Enum,
				default: 'attempt',
				enum_values: [
					'attempt',
					'sent',
					'retry',
					'bounce_hard',
					'bounce_soft',
					'suppressed',
					'unsubscribed',
					'failed',
				],
			),
			...$this->field(name: 'detail', type: MgrFieldType::Text, nullable: true),
			...$this->field(
				name: 'response',
				type: MgrFieldType::VarChar,
				constraint: 255,
				nullable: true,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_email_log');

		$this->modify_field_timestamp(table: 'atenda_email_log', column: 'create_date', on_update: false);
		$this->add_index(table: 'atenda_email_log', columns: ['message_id', 'type']);
		$this->add_foreign_key(
			table: 'atenda_email_log',
			column: 'message_id',
			ref_table: 'atenda_email_message',
			on_delete: 'CASCADE',
		);

		// atenda_email_suppression: who must not be written to, and why.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'account_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'email',
				type: MgrFieldType::VarChar,
				constraint: 191,
			),
			...$this->field(
				name: 'reason',
				type: MgrFieldType::Enum,
				default: 'hard_bounce',
				enum_values: ['hard_bounce', 'complaint', 'unsubscribe'],
			),
			...$this->field(
				name: 'source',
				type: MgrFieldType::VarChar,
				constraint: 64,
				nullable: true,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_email_suppression');

		$this->modify_field_timestamp(table: 'atenda_email_suppression', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_email_suppression', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_email_suppression', columns: ['account_id', 'email'], unique: true);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->modify_field_timestamp(table: 'atenda_email_suppression', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_email_suppression', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_email_suppression');
		$this->modify_field_timestamp(table: 'atenda_email_log', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_email_log');
		$this->modify_field_timestamp(table: 'atenda_email_message', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_email_message', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_email_message');
		$this->modify_field_timestamp(table: 'atenda_email_sender', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_email_sender', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_email_sender');

		$this->end_ddl_transaction();
	}
}
