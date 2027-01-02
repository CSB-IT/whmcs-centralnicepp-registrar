<?php

$_LANG['centralnicepp_dnssec_title'] = "DNSSEC";
$_LANG['centralnicepp_dnssec_intro'] = "Aggiungi qui il record DS della tua zona firmata. Un dominio con almeno un record DS risulta firmato presso il registro.";
$_LANG['centralnicepp_dnssec_success'] = "Le impostazioni DNSSEC sono state salvate.";
$_LANG['centralnicepp_dnssec_dsrecords'] = "Record DS";
$_LANG['centralnicepp_dnssec_none'] = "Questo dominio non ha record DS.";
$_LANG['centralnicepp_dnssec_addrecord'] = "Aggiungi record DS";
$_LANG['centralnicepp_dnssec_keytag'] = "Identificativo della chiave (key tag)";
$_LANG['centralnicepp_dnssec_algorithm'] = "Algoritmo";
$_LANG['centralnicepp_dnssec_digesttype'] = "Tipo di digest";
$_LANG['centralnicepp_dnssec_digest'] = "Digest (impronta)";
$_LANG['centralnicepp_dnssec_create'] = "Aggiungi";
$_LANG['centralnicepp_dnssec_delete'] = "Elimina";
$_LANG['centralnicepp_dnssec_confirmdelete'] = "Vuoi davvero eliminare questo record DS?";
$_LANG['centralnicepp_dnssec_err_keytag'] = "L'identificativo della chiave deve essere un numero compreso tra 0 e 65535.";
$_LANG['centralnicepp_dnssec_err_algorithm'] = "Algoritmo DNSSEC non supportato.";
$_LANG['centralnicepp_dnssec_err_digesttype'] = "Tipo di digest non supportato.";
$_LANG['centralnicepp_dnssec_err_digest'] = "Il digest deve essere una stringa esadecimale della lunghezza richiesta dal suo tipo.";
$_LANG['centralnicepp_dnssec_err_notfound'] = "Il record DS non è stato trovato.";

$_LANG['centralnicepp_error_generic'] = "Al momento il registro dei domini non è raggiungibile. Riprova più tardi.";
$_LANG['centralnicepp_error_notmanageable'] = "Al momento questo dominio non può essere gestito.";
$_LANG['centralnicepp_error_nocontacts'] = "Per questo dominio il registro non conserva dati di contatto; l'intestatario del dominio è il titolare dell'account.";
