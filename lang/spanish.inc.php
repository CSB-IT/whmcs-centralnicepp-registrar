<?php

$_LANG['centralnicepp_dnssec_title'] = "DNSSEC";
$_LANG['centralnicepp_dnssec_intro'] = "Añade aquí el registro DS de tu zona firmada. Un dominio con al menos un registro DS consta como firmado en el organismo de registro.";
$_LANG['centralnicepp_dnssec_success'] = "La configuración de DNSSEC se ha guardado.";
$_LANG['centralnicepp_dnssec_dsrecords'] = "Registros DS";
$_LANG['centralnicepp_dnssec_none'] = "Este dominio no tiene registros DS.";
$_LANG['centralnicepp_dnssec_addrecord'] = "Añadir registro DS";
$_LANG['centralnicepp_dnssec_keytag'] = "Identificador de clave (key tag)";
$_LANG['centralnicepp_dnssec_algorithm'] = "Algoritmo";
$_LANG['centralnicepp_dnssec_digesttype'] = "Tipo de digest";
$_LANG['centralnicepp_dnssec_digest'] = "Digest (huella)";
$_LANG['centralnicepp_dnssec_create'] = "Añadir";
$_LANG['centralnicepp_dnssec_delete'] = "Eliminar";
$_LANG['centralnicepp_dnssec_confirmdelete'] = "¿Seguro que quieres eliminar este registro DS?";
$_LANG['centralnicepp_dnssec_err_keytag'] = "El identificador de clave debe ser un número entre 0 y 65535.";
$_LANG['centralnicepp_dnssec_err_algorithm'] = "Algoritmo DNSSEC no compatible.";
$_LANG['centralnicepp_dnssec_err_digesttype'] = "Tipo de digest no compatible.";
$_LANG['centralnicepp_dnssec_err_digest'] = "El digest debe ser una cadena hexadecimal con la longitud que exige su tipo.";
$_LANG['centralnicepp_dnssec_err_notfound'] = "No se ha encontrado el registro DS.";

$_LANG['centralnicepp_error_generic'] = "No se ha podido conectar con el registro de dominios. Inténtalo de nuevo más tarde.";
$_LANG['centralnicepp_error_notmanageable'] = "Este dominio no se puede gestionar en este momento.";
$_LANG['centralnicepp_error_nocontacts'] = "El organismo de registro no guarda datos de contacto de este dominio; el titular del dominio es el titular de la cuenta.";
