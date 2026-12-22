<?php

defined('BASEPATH') or exit('No direct script access allowed');

$lang['saml_error_invalid_signature']      = 'La respuesta SAML no está firmada con la clave del proveedor de identidad configurado, o la firma no cubre la aserción. Se rechaza el inicio de sesión.';
$lang['saml_error_wrong_audience']         = 'La aserción se emitió para otro proveedor de servicio (su Audience no es esta instalación). Se rechaza el inicio de sesión.';
$lang['saml_error_assertion_expired']      = 'La aserción ya no es válida: ha pasado su ventana de validez. Vuelve a iniciar sesión para obtener otra.';
$lang['saml_error_assertion_not_yet_valid'] = 'La aserción aún no es válida: su ventana de validez no ha empezado. Revisa el reloj de este servidor.';
$lang['saml_error_wrong_in_response_to']   = 'La aserción responde a una petición de inicio de sesión que esta sesión no hizo. Vuelve a iniciar sesión desde este sitio.';
$lang['saml_error_wrong_destination']      = 'La aserción iba dirigida a otro extremo de este proveedor de servicio. Revisa la URL de Assertion Consumer Service publicada en los metadatos.';
$lang['saml_error_replayed_assertion']     = 'Esta aserción ya se había usado. Vuelve a iniciar sesión para obtener otra.';
$lang['saml_error_decryption_failed']      = 'No se pudo descifrar la aserción con la clave configurada, o llegó sin cifrar cuando se exige cifrado.';
$lang['saml_error_status_not_success']     = 'El proveedor de identidad no autenticó al usuario: la respuesta trae un estado de error.';
$lang['saml_error_invalid_response']       = 'La respuesta SAML está mal formada o no sigue el protocolo SAML 2.0.';
$lang['saml_error_identity_mapping_failed'] = 'El proveedor de identidad autenticó al usuario pero no envió una dirección de correo utilizable en los atributos configurados.';
$lang['saml_error_provisioning_disabled']  = 'No existe una cuenta con ese correo en esta instalación y la creación automática de cuentas está desactivada. Pide a un administrador que la cree.';
$lang['saml_error_idp_metadata_unavailable'] = 'No se pudieron cargar los metadatos del proveedor de identidad. Revisa la URL o el fichero configurados.';
$lang['saml_error_configuration_incomplete'] = 'La configuración SAML de esta instalación está incompleta: un administrador debe revisarla antes de que nadie pueda entrar.';
$lang['saml_error_user_inactive']       = 'La cuenta local existe pero no está activa. Un administrador debe activarla antes de que pueda entrar por el proveedor de identidad.';
$lang['saml_error_session_failed']         = 'El usuario se autenticó pero no se pudo abrir la sesión. Inténtalo de nuevo o contacta con un administrador.';
