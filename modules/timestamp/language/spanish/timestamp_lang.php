<?php

defined('BASEPATH') or exit('No direct script access allowed');

$lang['timestamp_title']  = 'Sellos de tiempo';
$lang['timestamp_intro']  = 'Cada huella sellada por esta instalación, con el resultado que da su token al releerlo del almacenamiento.';
$lang['timestamp_empty']  = 'Todavía no se ha sellado ninguna huella.';
$lang['timestamp_config_problems'] = 'Esta instalación no puede sellar hasta que se corrija su configuración de TSA';

$lang['timestamp_column_digest'] = 'Huella';
$lang['timestamp_column_date']   = 'Sellado';
$lang['timestamp_column_actor']  = 'Solicitado por';
$lang['timestamp_column_result'] = 'Verificación';
$lang['timestamp_actor_system']  = 'línea de comandos';

$lang['timestamp_error_login_required'] = 'Inicia sesión primero: los sellos no son públicos.';
$lang['timestamp_error_denied']         = 'No tienes permiso para leer los sellos de tiempo.';
$lang['timestamp_error_unreadable']     = 'No se pudieron leer los sellos.';

$lang['timestamp_verify_ok']               = 'El token lleva esta huella: el sello se sostiene.';
$lang['timestamp_verify_malformed']        = 'El token guardado no es un token de tiempo utilizable: el sello no es fiable.';
$lang['timestamp_verify_imprint_mismatch'] = 'El token no lleva esta huella: la firma no cuadra.';
