<?php

defined('BASEPATH') or exit('No direct script access allowed');

$lang['settings_error_key_required'] = 'A setting key is required.';
$lang['settings_error_value_required'] = 'A value is required.';
$lang['settings_error_invalid_key'] = 'The key may only hold letters, digits, dots, dashes and underscores, and must fit the configured length.';
$lang['settings_error_unknown_type'] = 'Unknown setting type: use string, int, bool, json or secret.';
$lang['settings_error_bad_value'] = 'The value does not fit its declared type.';
$lang['settings_error_type_mismatch'] = 'The key is already stored with another type; delete it before changing the type.';
$lang['settings_error_unknown_scope'] = 'Unknown scope: use user, module or global.';
$lang['settings_error_module_required'] = 'The module scope needs the name of the module.';
$lang['settings_error_actor_required'] = 'A user setting can only be written by that same user.';
$lang['settings_error_not_allowed'] = 'You are not allowed to change this setting.';
$lang['settings_error_not_found'] = 'The setting is not defined.';
$lang['settings_error_query_failed'] = 'The setting could not be read or written.';
$lang['settings_error_no_encryption_key'] = 'Secrets cannot be stored: this project has no encryption key yet. Generate one with manager/tools/generate_enc_key.';
$lang['settings_error_encrypt_failed'] = 'The secret could not be encrypted.';
$lang['settings_error_decrypt_failed'] = 'The stored secret could not be decrypted with this project\'s key.';
$lang['settings_msg_saved'] = 'Setting saved successfully.';
$lang['settings_msg_deleted'] = 'Setting deleted successfully.';
$lang['settings_msg_nothing_deleted'] = 'There was no stored value to delete.';
