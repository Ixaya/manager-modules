<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| System settings (module settings)
| -------------------------------------------------------------------------
| A project overrides any of these by shipping its own
| application/config/settings.php: this file is the default, not the copy.
*/

// Prefix of the environment layer: mail.host becomes SETTINGS_MAIL_HOST.
$config['settings_env_prefix'] = mgr_env('SETTINGS_ENV_PREFIX', 'SETTINGS_');

// Config item holding the file layer, an array of key => native PHP value.
// A project sets it in its own application/config/settings.php:
//   $config['settings_file_values'] = ['mail.host' => 'smtp.example.com'];
$config['settings_file_values_item'] = 'settings_file_values';

// Language of the module's own messages; empty follows the request/framework
// language (english, spanish).
$config['settings_language'] = mgr_env('SETTINGS_LANGUAGE', '');

$config['settings_key_max_length'] = mgr_env_int('SETTINGS_KEY_MAX_LENGTH', 128);

// Group level allowed to read at all; 0 is every signed-in user.
$config['settings_read_level'] = mgr_env_int('SETTINGS_READ_LEVEL', 0);

// Group level that writes module and global values, unless the project names a
// permission below and installs a checker. 10 is LEVEL_ADMIN.
$config['settings_admin_level'] = mgr_env_int('SETTINGS_ADMIN_LEVEL', defined('LEVEL_ADMIN') ? LEVEL_ADMIN : 10);

// Permission each action needs, for the project's own RBAC. An empty name means
// "no permission check, fall back to the level above". A user writing their own
// values needs no permission beyond being signed in.
$config['settings_permissions'] = [
	'read'         => mgr_env('SETTINGS_READ_PERMISSION', ''),
	'write_own'    => mgr_env('SETTINGS_WRITE_OWN_PERMISSION', ''),
	'write_module' => mgr_env('SETTINGS_WRITE_MODULE_PERMISSION', ''),
	'write_global' => mgr_env('SETTINGS_WRITE_GLOBAL_PERMISSION', ''),
];

// callable(int $user_id, string $permission): bool — the project's RBAC bridge.
// Null keeps the level-based rule above.
$config['settings_permission_checker'] = null;

// Keys whose value never leaves the server in clear, whatever layer answers —
// a key that only the file or environment layer defines has no stored type to
// say so. Exact names, or a prefix ending in '*'. A stored secret is always
// masked, whether or not it is listed here.
$config['settings_secret_keys'] = [];

// Days a change stays in settings_audit; settings/tools/prune_audit applies it.
$config['settings_audit_retention_days'] = mgr_env_int('SETTINGS_AUDIT_RETENTION_DAYS', 365);

// Where a change is recorded: auto (the audit module when it is installed, this
// module's settings_audit otherwise), own (always settings_audit) or module
// (only ixaya/manager-module-audit, refusing the write when it is absent).
$config['settings_audit_target'] = mgr_env('SETTINGS_AUDIT_TARGET', 'auto');
