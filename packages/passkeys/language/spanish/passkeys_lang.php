<?php

defined('BASEPATH') or exit('No direct script access allowed');

$lang['passkeys_register_title']       = 'Tus passkeys';
$lang['passkeys_register_intro']       = 'Una passkey te identifica sin contraseña. La llave se queda en tu dispositivo; este servidor guarda sólo su mitad pública.';
$lang['passkeys_register_add']         = 'Añadir una passkey';
$lang['passkeys_register_name']        = 'Nombre de esta llave';
$lang['passkeys_register_name_help']   = 'Algo que reconozcas después, por ejemplo «Portátil Windows Hello».';
$lang['passkeys_register_empty']       = 'Todavía no tienes passkeys.';
$lang['passkeys_register_done']        = 'Passkey registrada.';
$lang['passkeys_register_remove']      = 'Quitar';
$lang['passkeys_register_rename']      = 'Renombrar';
$lang['passkeys_register_created']     = 'Alta';
$lang['passkeys_register_last_used']   = 'Último uso';
$lang['passkeys_register_cloned']      = 'Marcada: esta llave se usó desde dos sitios';
$lang['passkeys_login_title']          = 'Entrar con una passkey';
$lang['passkeys_login_intro']          = 'Usa la llave de este dispositivo. No hace falta escribir el usuario.';
$lang['passkeys_login_button']         = 'Usar una passkey';
$lang['passkeys_login_username']       = 'Usuario';
$lang['passkeys_login_username_help']  = 'Opcional: limita la llave que ofrece el navegador.';
$lang['passkeys_login_password']       = 'Contraseña';
$lang['passkeys_login_password_button'] = 'Entrar con la contraseña';
$lang['passkeys_login_password_step']  = 'Tu llave está verificada. Escribe la contraseña para terminar.';
$lang['passkeys_login_done']           = 'Sesión iniciada.';

$lang['passkeys_error_login_required']         = 'Inicia sesión primero.';
$lang['passkeys_error_credentials_required']   = 'Escribe tu usuario y tu contraseña.';
$lang['passkeys_error_password_invalid']       = 'El usuario o la contraseña no son correctos.';
$lang['passkeys_error_passkey_required']       = 'Esta cuenta tiene una passkey y esta instalación la exige. Entra con tu passkey.';
$lang['passkeys_error_challenge_invalid']      = 'Ese desafío ya no vale: se usó o caducó. Vuelve a intentarlo.';
$lang['passkeys_error_ticket_invalid']         = 'El inicio de sesión tardó demasiado. Empieza de nuevo con tu passkey.';
$lang['passkeys_error_origin_mismatch']        = 'Tu llave no puede verificar este dominio. Abre el panel en su dirección habitual e inténtalo otra vez.';
$lang['passkeys_error_relying_party_mismatch'] = 'Tu llave se registró para otro sitio, así que no puede responder aquí.';
$lang['passkeys_error_credential_already_registered'] = 'Esta passkey ya está registrada.';
$lang['passkeys_error_credential_unknown']     = 'Esa passkey no está registrada en esta cuenta.';
$lang['passkeys_error_credential_of_another_user'] = 'Esa passkey pertenece a otra cuenta.';
$lang['passkeys_error_credential_malformed']   = 'El navegador envió una respuesta incompleta. Inténtalo otra vez.';
$lang['passkeys_error_credential_invalid']     = 'No se pudo verificar la respuesta de la llave. Inténtalo otra vez.';
$lang['passkeys_error_credential_not_found']   = 'Esa passkey no está en tu cuenta.';
$lang['passkeys_error_credential_not_stored']  = 'La llave se verificó pero no se pudo guardar. Inténtalo otra vez.';
$lang['passkeys_error_user_verification_required'] = 'Tu llave no confirmó que eres tú (PIN o biometría). Repite el paso completo.';
$lang['passkeys_error_algorithm_unsupported']  = 'Esta llave usa un algoritmo de firma que esta instalación no acepta.';
$lang['passkeys_error_attestation_invalid']    = 'La llave no pudo demostrar su procedencia, así que se rechazó el registro.';
$lang['passkeys_error_cloned_credential']      = 'Esta llave se usó desde dos sitios a la vez: se rechazó el acceso y la llave quedó marcada. Consulta con un administrador.';
$lang['passkeys_error_user_inactive']          = 'La cuenta no está activa. Un administrador debe activarla.';
$lang['passkeys_error_session_failed']         = 'La llave se verificó pero no se pudo abrir la sesión. Inténtalo otra vez.';
$lang['passkeys_error_configuration_incomplete'] = 'Las passkeys no están configuradas en esta instalación: un administrador debe fijar su dirección.';
$lang['passkeys_error_internal_error']         = 'No se pudo completar el acceso. Inténtalo otra vez o consulta con un administrador.';
