<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Atenda branding: Per-tenant brand, with an optional per-event override, and its assets.
 *
 * One module, its own tables, foreign keys only inside the module: a
 * cross-module id is an indexed integer this migration does not constrain,
 * because the module order a migration run sees is alphabetical, not
 * dependency order (see ARCHITECTURE-ATENDA-V1.md, decision D-ATENDA-3).
 */
class Migration_Atenda_branding extends MGR_Migration_builder
{
	public function up()
	{
		$this->start_ddl_transaction();

		// atenda_brand: event_id = 0 is the tenant's default brand; a row with event_id > 0 overrides it.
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
				default: 0,
			),
			...$this->field(
				name: 'primary_color',
				type: MgrFieldType::Char,
				constraint: 7,
				default: '#111111',
			),
			...$this->field(
				name: 'secondary_color',
				type: MgrFieldType::Char,
				constraint: 7,
				default: '#666666',
			),
			...$this->field(
				name: 'accent_color',
				type: MgrFieldType::Char,
				constraint: 7,
				default: '#0055ff',
			),
			...$this->field(
				name: 'logo_url',
				type: MgrFieldType::VarChar,
				constraint: 255,
				nullable: true,
			),
			...$this->field(
				name: 'favicon_url',
				type: MgrFieldType::VarChar,
				constraint: 255,
				nullable: true,
			),
			...$this->field(
				name: 'background_url',
				type: MgrFieldType::VarChar,
				constraint: 255,
				nullable: true,
			),
			...$this->field(
				name: 'custom_domain',
				type: MgrFieldType::VarChar,
				constraint: 191,
				nullable: true,
				unique: true,
			),
			...$this->field(name: 'domain_verified_at', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(
				name: 'support_email',
				type: MgrFieldType::VarChar,
				constraint: 191,
				nullable: true,
			),
			...$this->field(
				name: 'status',
				type: MgrFieldType::Enum,
				default: 'active',
				enum_values: ['draft', 'active'],
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_brand');

		$this->modify_field_timestamp(table: 'atenda_brand', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_brand', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_brand', columns: ['account_id', 'event_id'], unique: true);

		// atenda_brand_asset: Every file a brand resolved: kept so a published page never points at a dead URL.
		$this->dbforge->add_field([
			...$this->field_id('id'),
			...$this->field(
				name: 'brand_id',
				type: MgrFieldType::Int,
				unsigned: true,
			),
			...$this->field(
				name: 'kind',
				type: MgrFieldType::Enum,
				default: 'logo',
				enum_values: ['logo', 'favicon', 'background', 'sponsor_bar'],
			),
			...$this->field(
				name: 'url',
				type: MgrFieldType::VarChar,
				constraint: 255,
			),
			...$this->field(
				name: 'width',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(
				name: 'height',
				type: MgrFieldType::Int,
				unsigned: true,
				nullable: true,
			),
			...$this->field(name: 'create_date', type: MgrFieldType::Timestamp, nullable: true),
			...$this->field(name: 'last_update', type: MgrFieldType::Timestamp, nullable: true),
		]);

		$this->dbforge->add_key('id', true);
		$this->dbforge->create_table('atenda_brand_asset');

		$this->modify_field_timestamp(table: 'atenda_brand_asset', column: 'create_date', on_update: false);
		$this->modify_field_timestamp(table: 'atenda_brand_asset', column: 'last_update', on_update: true);
		$this->add_index(table: 'atenda_brand_asset', columns: ['brand_id', 'kind']);
		$this->add_foreign_key(
			table: 'atenda_brand_asset',
			column: 'brand_id',
			ref_table: 'atenda_brand',
			on_delete: 'RESTRICT',
		);

		$this->end_ddl_transaction();
	}

	public function down()
	{
		$this->start_ddl_transaction();

		$this->modify_field_timestamp(table: 'atenda_brand_asset', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_brand_asset', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_brand_asset');
		$this->modify_field_timestamp(table: 'atenda_brand', column: 'last_update', on_update: false, default: false);
		$this->modify_field_timestamp(table: 'atenda_brand', column: 'create_date', on_update: false, default: false);
		$this->dbforge->drop_table('atenda_brand');

		$this->end_ddl_transaction();
	}
}
