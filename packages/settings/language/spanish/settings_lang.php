<?php

defined('BASEPATH') or exit('No direct script access allowed');

$lang['settings_error_key_required'] = 'Hace falta la clave del ajuste.';
$lang['settings_error_value_required'] = 'Hace falta el valor.';
$lang['settings_error_invalid_key'] = 'La clave solo admite letras, dígitos, puntos, guiones y guiones bajos, y debe caber en la longitud configurada.';
$lang['settings_error_unknown_type'] = 'Tipo de ajuste desconocido: usa string, int, bool, json o secret.';
$lang['settings_error_bad_value'] = 'El valor no encaja con el tipo declarado.';
$lang['settings_error_type_mismatch'] = 'La clave ya está guardada con otro tipo; bórrala antes de cambiar el tipo.';
$lang['settings_error_unknown_scope'] = 'Ámbito desconocido: usa user, module o global.';
$lang['settings_error_module_required'] = 'El ámbito de módulo necesita el nombre del módulo.';
$lang['settings_error_actor_required'] = 'Un ajuste de usuario solo lo puede escribir ese mismo usuario.';
$lang['settings_error_not_allowed'] = 'No tienes permiso para cambiar este ajuste.';
$lang['settings_error_not_found'] = 'El ajuste no está definido.';
$lang['settings_error_query_failed'] = 'No se pudo leer ni escribir el ajuste.';
$lang['settings_error_no_encryption_key'] = 'No se pueden guardar secretos: este proyecto aún no tiene clave de cifrado. Genérala con manager/tools/generate_enc_key.';
$lang['settings_error_encrypt_failed'] = 'No se pudo cifrar el secreto.';
$lang['settings_error_decrypt_failed'] = 'El secreto guardado no se pudo descifrar con la clave de este proyecto.';
$lang['settings_msg_saved'] = 'Ajuste guardado correctamente.';
$lang['settings_msg_deleted'] = 'Ajuste borrado correctamente.';
$lang['settings_msg_nothing_deleted'] = 'No había ningún valor guardado que borrar.';
