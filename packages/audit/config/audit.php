<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
|--------------------------------------------------------------------------
| Who may read and who may purge
|--------------------------------------------------------------------------
|
| Deny by default, and that is the point: reading the audit trail is its own
| permission, never a side effect of being an administrator. A project grants
| it by listing a group name, a group level, or both — an empty list and a
| null level grant nothing.
|
| When `ixaya/manager-module-rbac` is installed, point audit_ability_resolver
| at a callable that answers the slug instead and these two lists stop being
| consulted:
|
|	$config['audit_ability_resolver'] = ['My_rbac_bridge', 'can'];
|
| The callable receives (string $ability, int $user_id) and returns bool.
|
*/
$config['audit_abilities'] = [
	'audit.view'  => ['groups' => [], 'level' => null],
	'audit.purge' => ['groups' => [], 'level' => null],
];

$config['audit_ability_resolver'] = null;

/*
|--------------------------------------------------------------------------
| Recording
|--------------------------------------------------------------------------
|
| audit_strict FALSE is the production answer to requirement 7: a failed
| audit write is logged and dropped so the user's own operation still
| succeeds. TRUE rethrows it, which is what a development or compliance-
| critical project wants — the trade-off it buys is documented in the
| README, not hidden here.
|
| audit_chain seals every entry with the hash of the one before it. Off, the
| two hash columns stay null and verify() answers nothing was sealed.
|
*/
$config['audit_strict'] = false;
$config['audit_chain']  = true;

/*
|--------------------------------------------------------------------------
| Purging
|--------------------------------------------------------------------------
|
| Purging is an explicit, logged act: it needs `audit.purge`, it needs this
| switch, and it records its own entry. audit_purge_chunk is how many rows
| one DELETE takes, so a long purge does not hold one transaction open.
|
*/
$config['audit_purge_enabled'] = false;
$config['audit_purge_chunk']   = 1000;

/*
|--------------------------------------------------------------------------
| Reading and exporting
|--------------------------------------------------------------------------
|
| audit_max_limit caps what a caller may ask for; audit_export_max_rows caps
| a single export, which is deliberately bounded so one request cannot pull
| an unbounded table into memory.
|
*/
$config['audit_default_limit']   = 50;
$config['audit_max_limit']       = 200;
$config['audit_export_max_rows'] = 10000;
$config['audit_verify_chunk']    = 500;
