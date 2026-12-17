<?php

defined('BASEPATH') or exit('No direct script access allowed');

$lang['oidc_error_not_configured']       = 'Esta instalación no tiene configurado el inicio de sesión único.';
$lang['oidc_error_provider']             = 'El proveedor de identidad rechazó el intento de inicio de sesión.';
$lang['oidc_error_state']                = 'El intento de inicio de sesión ya no es válido. Vuelve a empezar desde la página de acceso.';
$lang['oidc_error_malformed']            = 'El proveedor de identidad respondió con un token que esta instalación no puede leer.';
$lang['oidc_error_algorithm']            = 'El proveedor de identidad firmó el token con un algoritmo que esta instalación no acepta.';
$lang['oidc_error_signature']            = 'La firma del token no se verifica con las claves del proveedor de identidad.';
$lang['oidc_error_issuer']               = 'El token no lo emitió el proveedor de identidad configurado.';
$lang['oidc_error_audience']             = 'El token se emitió para otra aplicación.';
$lang['oidc_error_expired']              = 'El token ha caducado. Vuelve a iniciar sesión.';
$lang['oidc_error_issued_in_future']     = 'El token aún no es válido. Revisa el reloj del servidor.';
$lang['oidc_error_nonce']                = 'El token no pertenece a este intento de inicio de sesión.';
$lang['oidc_error_token_endpoint']       = 'El proveedor de identidad no entregó un token utilizable.';
$lang['oidc_error_userinfo']             = 'El proveedor de identidad no pudo confirmar esta cuenta.';
$lang['oidc_error_discovery']            = 'No se pudo leer la configuración del proveedor de identidad.';
$lang['oidc_error_http']                 = 'El proveedor de identidad no respondió.';
$lang['oidc_error_email_missing']        = 'El proveedor de identidad no envió un correo para esta cuenta.';
$lang['oidc_error_email_unverified']     = 'El proveedor de identidad no ha verificado este correo, así que no se puede enlazar con una cuenta local.';
$lang['oidc_error_user_not_provisioned'] = 'Esta cuenta no tiene usuario en esta instalación. Pide acceso a un administrador.';
$lang['oidc_error_user_inactive']        = 'Esta cuenta no está activa.';
$lang['oidc_error_session']              = 'No se pudo iniciar la sesión.';
